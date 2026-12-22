<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ShortLink;
use App\Models\User;

/**
 * Members create links and edit their own. Managers and the owner edit any
 * link in the workspace and export counts. Every check reloads the membership.
 */
class ShortLinkPolicy
{
    public function view(User $user, ShortLink $link): bool
    {
        return $link->workspace->roleOf($user)?->atLeast(Role::Member) ?? false;
    }

    public function update(User $user, ShortLink $link): bool
    {
        $role = $link->workspace->roleOf($user);

        if (! $role) {
            return false;
        }

        return $role->atLeast(Role::Manager) || (int) $link->created_by === (int) $user->getKey();
    }

    public function delete(User $user, ShortLink $link): bool
    {
        return $this->update($user, $link);
    }

    public function export(User $user, ShortLink $link): bool
    {
        return $link->workspace->roleOf($user)?->atLeast(Role::Manager) ?? false;
    }
}
