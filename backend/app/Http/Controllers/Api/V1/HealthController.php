<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Public liveness check for uptime monitoring. Reveals nothing beyond
 * "up / database reachable".
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('select 1');
            $db = true;
        } catch (Throwable) {
            $db = false;
        }

        return ApiResponse::ok(
            ['status' => $db ? 'ok' : 'degraded', 'database' => $db, 'time' => now()->toIso8601String()],
            status: $db ? 200 : 503,
        );
    }
}
