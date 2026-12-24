<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/**
 * Who may see and support which accounts.
 * Only the developer supports accounts (the owner's). Nobody manages their own account through these routes, and nobody can
 * manage the developer account through the API.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }

    public function view(User $actor, User $target): bool
    {
        return $this->manage($actor, $target);
    }

    public function create(User $actor): bool
    {
        return $actor->can(Permission::UsersManage->value);
    }

    public function manage(User $actor, User $target): bool
    {
        return $actor->can(Permission::UsersManage->value)
            && $target->removed_at === null
            && $actor->id !== $target->id
            && in_array($target->role, $actor->role->manageableRoles(), true);
    }
}
