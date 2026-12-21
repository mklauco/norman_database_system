<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Backend\Manual;
use App\Models\User;

class ManualPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'super_admin']);
    }

    public function view(User $user, Manual $manual): bool
    {
        return $manual->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole('super_admin');
    }

    public function update(User $user, Manual $manual): bool
    {
        return $user->hasRole('super_admin');
    }
}
