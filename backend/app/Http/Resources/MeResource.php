<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * The signed-in user plus the permission names the frontend uses to decide
 * what to show. (The server still checks every request.)
 */
class MeResource extends UserResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'permissions' => $this->getAllPermissions()->pluck('name')->diff($this->personallyBlocked())->sort()->values()->all(),
            // Bottom tabs the developer has hidden for the shop manager.
            'layout' => \App\Support\Layout::current(),
            'hidden_tabs' => $this->role === \App\Enums\Role::Seller ? array_values((array) (\App\Models\Setting::get('hidden_tabs') ?? [])) : [],
        ];
    }
}
