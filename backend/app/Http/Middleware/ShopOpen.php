<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use App\Support\Maintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * During maintenance the app answers only "who am I", the live stream and sign-out for the
 * people it applies to; everything else waits (offline sales stay queued
 * on the phone and are sent once the shop is open again).
 */
class ShopOpen
{
    /** The live stream stays open so the phone hears the moment maintenance ends. */
    private const ALWAYS = ['auth.me', 'auth.logout', 'notifications.stream'];

    public function handle(Request $request, Closure $next): Response
    {
        $info = Maintenance::forUser($request->user());
        if ($info !== null && ! in_array($request->route()?->getName(), self::ALWAYS, true)) {
            return ApiResponse::error($info['message'], 'MAINTENANCE', 503, ['until' => [$info['until'] ?? '']]);
        }

        return $next($request);
    }
}
