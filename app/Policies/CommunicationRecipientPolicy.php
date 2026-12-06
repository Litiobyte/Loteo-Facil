<?php

namespace App\Policies;

use App\Models\CommunicationRecipient;
use App\Models\User;

class CommunicationRecipientPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'super_admin', 'propietario']);
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, CommunicationRecipient $communicationRecipient): bool
    {
        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            return true;
        }

        return $user->hasRole('propietario')
            && $communicationRecipient->communication->status === 'published'
            && ($communicationRecipient->propietario->user_id === $user->id
                || $user->secondary_propietario_id === $communicationRecipient->propietario_id);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, CommunicationRecipient $communicationRecipient): bool
    {
        return false;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, CommunicationRecipient $communicationRecipient): bool
    {
        return false;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, CommunicationRecipient $communicationRecipient): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, CommunicationRecipient $communicationRecipient): bool
    {
        return false;
    }
}
