<?php

namespace App\Enums;

/**
 * The two user roles. The value is stored in users.role and is also the
 * name of the matching spatie role that carries the permissions.
 *
 * ShopStock is for one shop: the owner (seller) runs it and sells herself;
 * the developer supports her account (password resets, unlocks).
 */
enum Role: string
{
    case Developer = 'developer';
    case Seller = 'seller';

    public function label(): string
    {
        return match ($this) {
            self::Developer => 'Developer',
            self::Seller => 'Shop manager',
        };
    }

    /**
     * Roles whose accounts this role may support (reset password, unlock,
     * deactivate). Only the developer supports the owner.
     *
     * @return list<self>
     */
    public function manageableRoles(): array
    {
        return match ($this) {
            self::Developer => [self::Seller],
            self::Seller => [],
        };
    }
}
