<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard): JsonResponse
    {
        abort_unless($request->user()->can(Permission::SalesView->value), 403);
        $request->validate([
            'period' => ['nullable', 'in:today,week,month'],
        ]);

        return ApiResponse::ok($dashboard->summary($request->input('period', 'month')));
    }
}
