<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin', 'propietario']);
    }

    public function view(User $user, User $model): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin')) {
            return $model->hasRole('propietario');
        }

        if ($user->hasRole('propietario')) {
            return $user->is($model);
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'admin']);
    }

    public function update(User $user, User $model): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin')) {
            return $model->hasRole('propietario');
        }

        return false;
    }

    public function delete(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return false;
        }

        return $user->hasRole('super_admin');
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasRole('super_admin');
    }

    public function block(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return ! $model->hasRole('super_admin');
        }

        if ($user->hasRole('admin')) {
            return $model->hasRole('propietario');
        }

        return false;
    }

    public function changeAssociatedPassword(User $user, User $model): bool
    {
        return $user->hasRole('propietario')
            && $model->hasRole('propietario')
            && ! $model->hasAnyRole(['admin', 'super_admin'])
            && $user->propietario !== null
            && $model->propietario?->is($user->propietario) === true;
    }
}
