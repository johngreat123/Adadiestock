<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Category;
use App\Models\User;

/**
 * Everyone signed in can read categories (they drive the filter chips);
 * only the owner (and developer, for support) can change them.
 */
class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Category $category): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::CategoriesManage->value);
    }

    public function update(User $user, Category $category): bool
    {
        return $user->can(Permission::CategoriesManage->value);
    }

    public function reorder(User $user): bool
    {
        return $user->can(Permission::CategoriesManage->value);
    }

    public function delete(User $user, Category $category): bool
    {
        return $user->can(Permission::CategoriesManage->value);
    }
}
