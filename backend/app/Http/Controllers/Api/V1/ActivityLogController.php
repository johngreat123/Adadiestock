<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\ApiResponse;
use App\Support\CurrentShop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only audit trail for the owner and developer.
 */
class ActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::ActivityView->value), 403);
        $request->validate(['before_id' => ['nullable', 'integer'], 'action' => ['nullable', 'string', 'max:60']]);

        $rows = ActivityLog::query()->with('user:id,name,role')
            // A shop person sees their own shop's trail, plus their own older entries.
            ->when(CurrentShop::active(), fn ($q) => $q->where(fn ($q) => $q->where('shop_id', CurrentShop::id())
                ->orWhere(fn ($q) => $q->whereNull('shop_id')->where('user_id', $request->user()->id))))
            ->when($request->filled('before_id'), fn ($q) => $q->where('id', '<', $request->integer('before_id')))
            ->when($request->filled('action'), fn ($q) => $q->where('action', 'like', addcslashes((string) $request->input('action'), '%_\\').'%'))
            ->orderByDesc('id')->limit(50)->get()
            ->map(fn (ActivityLog $l) => [
                'id' => $l->id,
                'action' => $l->action,
                'user' => $l->user?->name,
                'subject_type' => $l->subject_type ? class_basename($l->subject_type) : null,
                'subject_id' => $l->subject_id,
                'old_values' => $l->old_values,
                'new_values' => $l->new_values,
                'ip' => $l->ip,
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        return ApiResponse::ok($rows, ['next_before_id' => $rows->last()['id'] ?? null]);
    }
}
