<?php

namespace App\Http\Resources;

use App\Enums\Role;
use App\Models\Setting;
use App\Support\Layout;
use App\Support\Maintenance;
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
            'layout' => Layout::current(),
            'hidden_tabs' => $this->role === Role::Seller
                ? array_values(array_unique([...(array) (Setting::get('hidden_tabs') ?? []), ...$this->personallyHiddenTabs()]))
                : [],
            // Set by support: the app shows a "back soon" screen instead of working.
            'maintenance' => Maintenance::forUser($this->resource),
            // Their own shop (null: they are asked to create one). The developer has none.
            'shop' => $this->role === Role::Developer ? null : $this->resource->shop?->summary(),
            'needs_shop' => $this->role !== Role::Developer && $this->resource->shop === null,
            // Confirmed with the 6-digit code: needed to email data, export it or close the account.
            'email_verified' => $this->resource->hasVerifiedEmail(),
        ];
    }
}
