<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Business settings (owner). Every change is audit-logged with old and new
 * values.
 */
class SettingController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SettingsManage->value), 403);

        return ApiResponse::ok(Setting::allValues());
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SettingsManage->value), 403);
        $data = $request->validate([
            'business_name' => ['sometimes', 'string', 'min:2', 'max:80'],
        ]);

        DB::transaction(function () use ($data, $request) {
            $before = Setting::allValues();
            foreach ($data as $key => $value) {
                if ($before[$key] === $value) {
                    continue;
                }
                Setting::put($key, $value, $request->user()->id);
                $this->logger->log('settings.updated', old: [$key => $before[$key]], new: [$key => $value]);
            }
        });

        return ApiResponse::ok(Setting::allValues());
    }
}
