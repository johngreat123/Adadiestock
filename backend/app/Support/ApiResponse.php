<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;

/**
 * The single response envelope used by every API endpoint.
 *
 *   success: { "success": true,  "data": …, "meta": { … } }
 *   error:   { "success": false, "message": "…", "code": "…", "errors": { … } }
 */
final class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function ok(mixed $data = null, array $meta = [], int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $data,
            'meta' => (object) $meta,
        ], $status);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function error(string $message, string $code, int $status, array $errors = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'code' => $code,
            'errors' => (object) $errors,
        ], $status);
    }
}
