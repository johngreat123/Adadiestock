<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Product;
use App\Models\User;

/**
 * The owner and developer manage products. Checks use permissions, not
 * role names.
 */
class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ProductsView->value);
    }

    public function view(User $user, Product $product): bool
    {
        return $user->can(Permission::ProductsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ProductsManage->value);
    }

    public function update(User $user, Product $product): bool
    {
        return $user->can(Permission::ProductsManage->value);
    }

    public function changePrices(User $user, Product $product): bool
    {
        return $user->can(Permission::PricesChange->value);
    }

    public function archive(User $user, Product $product): bool
    {
        return $user->can(Permission::ProductsManage->value);
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->can(Permission::ProductsManage->value);
    }

    public function viewCost(User $user): bool
    {
        return $user->can(Permission::CostView->value);
    }
}
