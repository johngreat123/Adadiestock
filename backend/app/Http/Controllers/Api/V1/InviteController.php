<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\InviteToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Share links: each person gets their own encrypted link (and QR code).
 * Shares, opens and sign-ups through it are counted for the developer.
 */
class InviteController extends Controller
{
    /** My link and how it is doing. */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $path = '/join/'.InviteToken::make($user->id);

        return ApiResponse::ok([
            'path' => $path,
            'shared' => (int) $user->invites_shared,
            'opens' => (int) $user->invite_opens,
            'joined' => User::query()->where('referred_by', $user->id)->count(),
        ]);
    }

    /** The share button was used (WhatsApp, SMS, copy, poster…). */
    public function shared(Request $request): JsonResponse
    {
        $request->validate(['via' => ['nullable', 'string', 'in:whatsapp,sms,share,copy,poster,qr']]);
        $user = $request->user();
        $user->increment('invites_shared');

        return ApiResponse::ok(['shared' => (int) $user->fresh()->invites_shared]);
    }

    /** Someone opened a link (no sign-in). Counted once a day per network and link. */
    public function opened(Request $request): JsonResponse
    {
        $id = InviteToken::read((string) $request->input('code'));
        if ($id !== null && Cache::add('invite:open:'.$id.':'.sha1((string) $request->ip()), 1, now()->addDay())) {
            User::query()->whereKey($id)->whereNull('removed_at')->increment('invite_opens');
        }

        return ApiResponse::ok(['ok' => $id !== null]); // same answer shape either way
    }
}
