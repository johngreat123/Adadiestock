<?php

namespace App\Http\Middleware;

use App\Services\Firewall;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First thing on every request: refuse blocked addresses, hacking tools and
 * attack probes before any app code runs.
 */
class FirewallGuard
{
    public function __construct(private readonly Firewall $firewall) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->firewall->enabled()) {
            return $next($request);
        }
        $ip = (string) $request->ip();
        if ($this->firewall->allowed($ip)) {
            return $next($request);
        }
        if ($this->firewall->isBanned($ip)) {
            return ApiResponse::error('Access from your network is blocked for a while. If this is a mistake, contact support.', 'IP_BLOCKED', 403);
        }
        $reason = $this->firewall->inspect($ip, $request->path(), (string) $request->getQueryString(), (string) $request->userAgent());
        if ($reason !== null) {
            return ApiResponse::error('Request blocked.', 'REQUEST_BLOCKED', 403);
        }

        return $next($request);
    }
}
