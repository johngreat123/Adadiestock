<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The phone app's routes accept only app sign-ins: a token made for another
 * tool (ability 'console' without '*') is refused here.
 */
class AppTokenOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();
        if ($token !== null && $token->can('console') && ! $token->can('*')) {
            return ApiResponse::error('This sign-in cannot be used in the app.', 'TOKEN_NOT_FOR_APP', 403);
        }

        return $next($request);
    }
}
