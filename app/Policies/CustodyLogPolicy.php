<?php

namespace App\Policies;

use App\Models\CustodyLog;
use App\Models\User;

class CustodyLogPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('custody.view');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, CustodyLog $custodyLog): bool
    {
        return $user->can('custody.view');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('custody.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, CustodyLog $custodyLog): bool
    {
        return $user->can('custody.edit');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, CustodyLog $custodyLog): bool
    {
        return $user->can('custody.delete');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, CustodyLog $custodyLog): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, CustodyLog $custodyLog): bool
    {
        return $user->hasRole('admin');
    }
}
