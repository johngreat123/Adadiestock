<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After a password reset the user holds a temporary password. Until they
 * choose a new one they may only read "me", log out or change the password.
 */
class EnsurePasswordChanged
{
    private const ALLOWED_ROUTES = ['auth.me', 'auth.logout', 'auth.change-password'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->must_change_password && ! $request->routeIs(...self::ALLOWED_ROUTES)) {
            return ApiResponse::error(
                'Please set a new password before continuing.',
                'PASSWORD_CHANGE_REQUIRED',
                403,
            );
        }

        return $next($request);
    }
}
