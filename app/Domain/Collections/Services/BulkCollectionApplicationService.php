<?php

namespace App\Domain\Collections\Services;

use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Models\Collection;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class BulkCollectionApplicationService
{
    public function __construct(private readonly CollectionApplicationService $applications) {}

    /**
     * @param  iterable<Collection>  $payments
     * @return array{payments: int, allocations: int}
     */
    public function applyAutomatically(iterable $payments, User $actor): array
    {
        abort_unless($actor->exists && $actor->hasAnyRole(['admin', 'super_admin']), 403);

        $ids = collect($payments)->pluck('id')->unique()->sort()->values();
        if ($ids->isEmpty()) {
            throw new DomainException('Seleccione al menos una recaudación.');
        }

        return DB::transaction(function () use ($ids, $actor): array {
            $allocationCount = 0;

            foreach ($ids as $id) {
                $payment = Collection::query()->lockForUpdate()->findOrFail($id);
                if ($payment->confirmation_status !== CollectionConfirmationStatus::Confirmed) {
                    throw new DomainException("La recaudación #{$id} no está confirmada.");
                }
                if (! in_array($payment->status, [CollectionStatus::PendingApplication, CollectionStatus::PartiallyApplied], true)) {
                    throw new DomainException("La recaudación #{$id} ya no admite aplicaciones.");
                }

                try {
                    $allocationCount += $this->applications->applyCollectionAutomatically($payment, createdBy: $actor->id)->count();
                } catch (DomainException $exception) {
                    throw new DomainException("La recaudación #{$id}: {$exception->getMessage()}", previous: $exception);
                }
            }

            return ['payments' => $ids->count(), 'allocations' => $allocationCount];
        }, 3);
    }
}
