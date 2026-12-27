<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\ActivityLogger;
use App\Support\ApiResponse;
use App\Support\CurrentShop;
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

        return ApiResponse::ok(self::values());
    }

    public function update(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SettingsManage->value), 403);
        $data = $request->validate([
            'business_name' => ['sometimes', 'string', 'min:2', 'max:80'],
        ]);

        DB::transaction(function () use ($data) {
            // The business name is the person's own shop's name.
            $shop = CurrentShop::shop();
            if ($shop !== null && isset($data['business_name']) && $shop->name !== trim($data['business_name'])) {
                $old = $shop->name;
                $shop->forceFill(['name' => trim($data['business_name'])])->save();
                $this->logger->log('settings.updated', $shop, old: ['business_name' => $old], new: ['business_name' => $shop->name]);
            }
        });

        return ApiResponse::ok(self::values());
    }

    /** @return array<string, mixed> */
    private static function values(): array
    {
        return ['business_name' => CurrentShop::name()] + Setting::allValues();
    }
}
