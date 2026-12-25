<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Device;
use App\Support\ApiResponse;
use App\Support\LiveEvents;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The bell: latest notifications, mark as read, and a live stream
 * (server-sent events) so new ones appear on the phone straight away.
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $device = Device::fromRequest($request)?->id;
        $items = $this->mine($user->id, $device)->orderByDesc('id')->limit(50)->get();

        return ApiResponse::ok(
            $items->map(fn (AppNotification $n) => $n->toPayload())->all(),
            meta: ['unread' => $this->unread($user->id, $device)],
        );
    }

    public function read(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:200'], 'ids.*' => ['integer']]);
        $this->mine($request->user()->id, Device::fromRequest($request)?->id)->whereNull('read_at')
            ->when(! empty($data['ids']), fn ($q) => $q->whereIn('id', $data['ids']))
            ->update(['read_at' => now()]);

        return ApiResponse::ok(['unread' => $this->unread($request->user()->id, Device::fromRequest($request)?->id)]);
    }

    /** Clear (delete) some of this person's notifications, or all of them. */
    public function clear(Request $request): JsonResponse
    {
        $data = $request->validate([
            'all' => ['sometimes', 'boolean'],
            'ids' => ['required_without:all', 'array', 'max:200'],
            'ids.*' => ['integer'],
        ]);
        $device = Device::fromRequest($request)?->id;
        $query = $this->mine($request->user()->id, $device);
        if (! ($data['all'] ?? false)) {
            $query->whereIn('id', $data['ids'] ?? []);
        }
        $cleared = $query->delete();

        return ApiResponse::ok(['cleared' => $cleared, 'unread' => $this->unread($request->user()->id, $device)]);
    }

    /**
     * Server-sent events. Each connection stays open for a short while
     * (shared hosting has few PHP workers), then the phone reconnects and
     * carries on from the last id it saw, so nothing is missed.
     *
     * Events: notification + unread (the bell); activity (every shop action
     * as it happens; ?activity=<last id> resumes); maintenance (sent first,
     * then whenever it switches for this person); account (permissions,
     * buttons, tabs or blocks changed: reload "who am I").
     */
    public function stream(Request $request): StreamedResponse
    {
        $userId = (int) $request->user()->id;
        $device = Device::fromRequest($request)?->id;
        $after = (int) ($request->header('Last-Event-ID') ?: $request->query('after', 0));
        $seconds = $request->boolean('once') ? 0 : (int) config('shopstock.notifications.stream_seconds', 25);
        $viewer = $request->user();
        $activityAfter = $request->filled('activity') ? max(0, (int) $request->query('activity')) : LiveEvents::latestId();
        $known = $request->query('account'); // the fingerprint the phone already has

        return response()->stream(function () use ($userId, $device, $after, $seconds, $viewer, $activityAfter, $known) {
            // Not in tests: the limit would stay and cut off later tests.
            if (! app()->runningUnitTests()) {
                @set_time_limit($seconds + 20);
            }
            // Send each event at once instead of holding it in PHP's buffer.
            if (! app()->runningUnitTests()) {
                while (ob_get_level() > 0) {
                    @ob_end_flush();
                }
            }
            echo "retry: 3000\n\n";
            $deadline = microtime(true) + $seconds;
            $maintenance = false; // not sent yet
            do {
                $state = LiveEvents::state($userId);
                if ($maintenance === false || $state['maintenance'] != $maintenance) {
                    echo 'event: maintenance'."\ndata: ".json_encode($state['maintenance'], JSON_UNESCAPED_SLASHES)."\n\n";
                    $maintenance = $state['maintenance'];
                }
                if ($state['account'] !== $known) {
                    echo "event: account\ndata: ".json_encode(['v' => $state['account'], 'active' => $state['active']])."\n\n";
                    $known = $state['account'];
                }
                if (! $state['active']) {
                    @flush();
                    break; // Blocked or removed: the phone reloads and is signed out.
                }
                foreach (LiveEvents::activity($activityAfter, $viewer) as $a) {
                    echo "event: activity\ndata: ".json_encode($a, JSON_UNESCAPED_SLASHES)."\n\n";
                }

                $rows = $this->mine($userId, $device)->where('id', '>', $after)->orderBy('id')->limit(50)->get();
                foreach ($rows as $n) {
                    echo "id: {$n->id}\nevent: notification\ndata: ".json_encode($n->toPayload(), JSON_UNESCAPED_SLASHES)."\n\n";
                    $after = $n->id;
                }
                echo $rows->isNotEmpty() ? "event: unread\ndata: {$this->unread($userId, $device)}\n\n" : ": ping\n\n";
                @flush();
                if (connection_aborted() || microtime(true) >= $deadline) {
                    break;
                }
                sleep(3);
            } while (true);
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',            // nginx: do not hold it back
            'X-LiteSpeed-Cache-Control' => 'no-cache', // LiteSpeed (cPanel)
        ]);
    }

    private function unread(int $userId, ?int $device = null): int
    {
        return $this->mine($userId, $device)->whereNull('read_at')->count();
    }

    /**
     * This person's notifications; a message sent to one device shows only there.
     *
     * @return Builder<AppNotification>
     */
    private function mine(int $userId, ?int $device): Builder
    {
        return AppNotification::query()->where('user_id', $userId)
            ->where(fn ($q) => $device === null ? $q->whereNull('device_id') : $q->whereNull('device_id')->orWhere('device_id', $device));
    }
}
