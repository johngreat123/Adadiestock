<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Device;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\MailCenter;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Devices: each phone/tablet registers itself after sign-in and on every
 * start (its own id, what kind of device, installed or not). The developer
 * sees them all and can message one person or one device.
 */
class DeviceController extends Controller
{
    /** The phone says who and what it is. */
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'uid' => ['required', 'uuid'],
            'type' => ['required', Rule::in(['phone', 'tablet', 'desktop'])],
            'os' => ['nullable', 'string', 'max:30'],
            'os_version' => ['nullable', 'string', 'max:20'],
            'brand' => ['nullable', 'string', 'max:40'],
            'model' => ['nullable', 'string', 'max:60'],
            'browser' => ['nullable', 'string', 'max:30'],
            'installed' => ['sometimes', 'boolean'],
            'screen' => ['nullable', 'string', 'max:20', 'regex:/^\d{2,5}x\d{2,5}$/'],
            'app_version' => ['nullable', 'string', 'max:20'],
            // Only sent when the person switched on "Share this phone's location" (More).
            'share_location' => ['sometimes', 'boolean'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'integer', 'between:0,100000'],
        ]);
        $location = [];
        if (array_key_exists('share_location', $data) && ! $data['share_location']) {
            $location = ['lat' => null, 'lng' => null, 'accuracy_m' => null, 'located_at' => null]; // switched off: forget it
        } elseif (isset($data['lat'], $data['lng'])) {
            $location = ['lat' => round((float) $data['lat'], 5), 'lng' => round((float) $data['lng'], 5), 'accuracy_m' => $data['accuracy_m'] ?? null, 'located_at' => now()];
        }
        $data = array_diff_key($data, ['share_location' => 1, 'lat' => 1, 'lng' => 1, 'accuracy_m' => 1]) + $location;
        $uid = strtolower($data['uid']);
        $device = Device::query()->firstOrNew(['uid' => $uid]);
        $isNew = ! $device->exists;
        $device->fill(array_merge(array_diff_key($data, ['uid' => 1]), [
            'user_id' => $request->user()->id,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 300),
            'last_seen_at' => now(),
        ]));
        $device->first_seen_at ??= now();
        $device->save();
        if ($isNew) {
            app(ActivityLogger::class)->log('device.registered', $device, new: ['code' => $device->code(), 'label' => $device->label(), 'installed' => $device->installed]);
        }

        return ApiResponse::ok($device->toSummary());
    }

    /** Developer: every device, newest first, with who uses it. */
    public function index(Request $request): JsonResponse
    {
        $this->admin($request);
        $devices = Device::query()->with('user')
            ->when($request->integer('user_id') > 0, fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->orderByDesc('last_seen_at')->limit(500)->get();

        return ApiResponse::ok($devices->map(fn (Device $d) => $d->toSummary())->all(), [
            'count' => $devices->count(),
            'installed' => $devices->where('installed', true)->count(),
        ]);
    }

    /** Developer: forget a device (lost or replaced phone). It registers again if used. */
    public function destroy(Request $request, Device $device, ActivityLogger $logger): JsonResponse
    {
        $this->admin($request);
        $logger->log('device.removed', null, old: ['code' => $device->code(), 'label' => $device->label()], actor: $request->user());
        $device->delete();

        return ApiResponse::ok(null);
    }

    /**
     * Developer: a message to one person (all their devices) or to one device.
     * It arrives live under the bell and as a banner. With "email" it is
     * also emailed to them, only once they have confirmed their email.
     */
    public function message(Request $request, ActivityLogger $logger): JsonResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'device_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'min:2', 'max:120'],
            'body' => ['nullable', 'string', $request->boolean('email') ? 'max:3000' : 'max:300'],
            'email' => ['sometimes', 'boolean'],
        ]);
        $user = User::query()->whereKey($data['user_id'])->whereNull('removed_at')->first();
        abort_if($user === null, 404);
        $device = null;
        if (! empty($data['device_id'])) {
            $device = Device::query()->whereKey($data['device_id'])->where('user_id', $user->id)->first();
            if ($device === null) {
                return ApiResponse::error('That device is not used by this person.', 'DEVICE_MISMATCH', 422);
            }
        }
        $body = isset($data['body']) ? trim($data['body']) : null;
        $email = (bool) ($data['email'] ?? false);
        if ($email) {
            if (! $user->hasVerifiedEmail() || ! filled($user->email)) {
                return ApiResponse::error("{$user->name} has not confirmed their email yet, so it cannot be emailed. Send it in the app only.", 'EMAIL_UNVERIFIED', 422);
            }
            // Sent first: if the mail server refuses, nothing is sent and it can be tried again.
            $error = app(MailCenter::class)->direct($user, trim($data['title']), $body ?: trim($data['title']));
            if ($error !== null) {
                return ApiResponse::error("The email was not sent: {$error}", 'MAIL_FAILED', 503);
            }
        }
        AppNotification::query()->create([
            'user_id' => $user->id, 'device_id' => $device?->id, 'type' => 'dev.message',
            'title' => trim($data['title']), 'body' => $body !== null && $body !== '' ? mb_strimwidth($body, 0, 300, '…') : null, 'link' => null,
        ]);
        $logger->log('device.message_sent', $user, new: ['to' => $device?->code() ?? sprintf('U-%04d', $user->id), 'title' => $data['title'], 'email' => $email], actor: $request->user());

        $to = $device ? $device->code().' ('.$user->name.')' : $user->name.' (all devices)';

        return ApiResponse::ok(['to' => $email ? $to.' and by email to '.$user->email : $to, 'emailed' => $email]);
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->can(Permission::SystemAdmin->value), 403);
    }
}
