<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AccountService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Account support for the developer: list, add, remove, reset password,
 * unlock, block (deactivate) and unblock or approve (activate) shop users.
 */
class UserController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $users = User::query()
            ->whereIn('role', $request->user()->role->manageableRoles())
            ->whereNull('removed_at')
            ->orderBy('role')->orderBy('name')
            ->get();

        return ApiResponse::ok(UserResource::collection($users));
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', User::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20', function ($attr, $value, $fail) {
                $phone = \App\Support\Phone::normalize($value);
                if ($phone === null) {
                    $fail('Enter a valid phone number, e.g. 024 123 4567.');
                } elseif (User::query()->where('phone', $phone)->exists()) {
                    $fail('Another account already uses this phone number.');
                }
            }],
        ]);
        $data['email'] = mb_strtolower(trim($data['email']));
        $result = $this->accounts->create($request->user(), $data);

        return ApiResponse::ok([
            'user' => new UserResource($result['user']->fresh()),
            'temporary_password' => $result['password'],
        ], status: 201);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        Gate::authorize('manage', $user);
        $before = clone $user;
        $this->accounts->remove($request->user(), $user);
        if ($before->isPending()) {
            app(\App\Services\Notifier::class)->resolvePending($before, 'removed');
        }

        return ApiResponse::ok(null);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return ApiResponse::ok(new UserResource($user));
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        Gate::authorize('manage', $user);
        $password = $this->accounts->resetPassword($request->user(), $user);

        return ApiResponse::ok([
            'user' => new UserResource($user->fresh()),
            'temporary_password' => $password,
        ]);
    }

    public function unlock(Request $request, User $user): JsonResponse
    {
        Gate::authorize('manage', $user);
        $this->accounts->unlock($request->user(), $user);

        return ApiResponse::ok(new UserResource($user->fresh()));
    }

    public function deactivate(Request $request, User $user): JsonResponse
    {
        Gate::authorize('manage', $user);
        $this->accounts->setActive($request->user(), $user, false);

        return ApiResponse::ok(new UserResource($user->fresh()));
    }

    public function activate(Request $request, User $user): JsonResponse
    {
        Gate::authorize('manage', $user);
        $wasPending = $user->isPending();
        $this->accounts->setActive($request->user(), $user, true);
        if ($wasPending) {
            app(\App\Services\MailCenter::class)->approved($user->fresh());
            app(\App\Services\Notifier::class)->resolvePending($user);
        }

        return ApiResponse::ok(new UserResource($user->fresh()));
    }
}
