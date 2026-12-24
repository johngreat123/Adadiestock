<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\MeResource;
use App\Services\AuthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request->identifier(),
            $request->validated('password'),
            $request->validated('device_name') ?? 'web',
        );

        return ApiResponse::ok([
            'token' => $result['token'],
            'expires_at' => $result['expires_at'],
            'user' => new MeResource($result['user']),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok(new MeResource($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->user());

        return ApiResponse::ok(null);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $this->auth->changePassword(
            $request->user(),
            $request->validated('current_password'),
            $request->validated('password'),
        );

        return ApiResponse::ok(new MeResource($request->user()->fresh()));
    }
}
