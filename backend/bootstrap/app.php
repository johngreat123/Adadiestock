<?php

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\AppTokenOnly;
use App\Http\Middleware\EnsureDatabaseUpToDate;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\FirewallGuard;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ShopOpen;
use App\Http\Middleware\UseShop;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Firewall runs before everything else, for the API and photo URLs alike.
        $middleware->prepend(FirewallGuard::class);
        $middleware->api(prepend: [ForceJsonResponse::class, EnsureDatabaseUpToDate::class], append: [SecurityHeaders::class]);
        $middleware->alias([
            'password.changed' => EnsurePasswordChanged::class,
            'app.token' => AppTokenOnly::class,
            'shop.open' => ShopOpen::class,
            'shop.use' => UseShop::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Every API error uses the same envelope: success, message, code, errors.
        $isApi = fn (Request $request) => $request->is('api/*');

        $exceptions->render(function (BusinessRuleException $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error($e->getMessage(), $e->errorCode, $e->status, $e->errors) : null;
        });
        $exceptions->render(function (ValidationException $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error('Please check the highlighted fields.', 'VALIDATION_FAILED', 422, $e->errors()) : null;
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error('Please log in.', 'UNAUTHENTICATED', 401) : null;
        });
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error('You do not have permission to do this.', 'FORBIDDEN', 403) : null;
        });
        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error('Not found.', 'NOT_FOUND', 404) : null;
        });
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error('Method not allowed.', 'METHOD_NOT_ALLOWED', 405) : null;
        });
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($isApi) {
            return $isApi($request) ? ApiResponse::error('Too many requests. Please wait and try again.', 'TOO_MANY_REQUESTS', 429) : null;
        });
        // abort(403/404/…) anywhere in the API → same envelope, debug mode or not.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApi) {
            if (! $isApi($request)) {
                return null;
            }
            [$code, $message] = match ($e->getStatusCode()) {
                403 => ['FORBIDDEN', 'You do not have permission to do this.'],
                404 => ['NOT_FOUND', 'Not found.'],
                503 => ['SERVICE_UNAVAILABLE', 'The service is temporarily unavailable.'],
                default => ['HTTP_ERROR', $e->getMessage() ?: 'Request could not be completed.'],
            };

            return ApiResponse::error($message, $code, $e->getStatusCode());
        });
        // A table or column is missing: a new version was uploaded and its
        // database changes have not run yet. Run them now (debug mode or not);
        // the app asks once more by itself.
        $exceptions->render(function (QueryException $e, Request $request) use ($isApi) {
            if (! $isApi($request) || ! in_array($e->errorInfo[0] ?? '', ['42S02', '42S22'], true)) {
                return null;
            }
            $result = EnsureDatabaseUpToDate::update(force: true);

            return $result['ok']
                ? ApiResponse::error('The app was just updated and its database has been brought up to date. Please try again.', 'DATABASE_UPDATED', 409)
                : ApiResponse::error('The database could not be updated: '.($result['error'] ?? 'unknown error').' Ask support to tap Update database.', 'DATABASE_OUTDATED', 503);
        });
        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            if (! $isApi($request) || config('app.debug')) {
                return null;
            }
            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            // A short reference, also written to the log, so support can find the cause.
            $ref = strtoupper(substr(sha1(uniqid('', true)), 0, 6));
            Log::error("API error {$ref}: ".$e->getMessage(), ['path' => $request->path(), 'exception' => $e::class]);

            return ApiResponse::error("Something went wrong on the server (ref {$ref}). Please try again.", 'SERVER_ERROR', $status);
        });
    })->create();
