<?php

namespace App\Domain\Collections\Services;

use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Models\Collection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OwnerCollectionService
{
    public function canDelete(Collection $payment, ?User $user): bool
    {
        return $user?->propietario !== null
            && $payment->propietario_id === $user->propietario->id
            && $payment->submitted_by_owner
            && in_array($payment->confirmation_status, [
                CollectionConfirmationStatus::Pending,
                CollectionConfirmationStatus::Rejected,
            ], true)
            && $payment->status === CollectionStatus::PendingApplication
            && (float) $payment->applied_amount === 0.0
            && ! $payment->allocations()->exists();
    }

    public function delete(Collection $payment, User $user): bool
    {
        return DB::transaction(function () use ($payment, $user): bool {
            $payment = Collection::query()->lockForUpdate()->findOrFail($payment->id);

            if (! $this->canDelete($payment, $user)) {
                throw ValidationException::withMessages([
                    'payment' => 'Solo puede eliminar sus pagos enviados pendientes o rechazados, sin aplicaciones. Los pagos aprobados no se pueden eliminar.',
                ]);
            }

            return (bool) $payment->delete();
        });
    }
}
