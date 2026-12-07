<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Accounting\Services\HistoricalPeriodGuard;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\HistoricalExternalIdentity;
use Closure;
use DomainException;
use Illuminate\Support\Facades\DB;

class ExpenseDeletionService
{
    public function __construct(private readonly HistoricalPeriodGuard $guard) {}

    /**
     * @param  Closure(): ?bool  $delete  Performs the Eloquent deletion and its events.
     */
    public function delete(Expense $expense, Closure $delete): ?bool
    {
        return DB::transaction(function () use ($expense, $delete): ?bool {
            $current = Expense::query()->findOrFail($expense->id);
            $date = $current->expense_date->toDateString();
            $this->guard->lockAndValidate($date);
            $identities = HistoricalExternalIdentity::query()
                ->where('identifiable_type', $expense->getMorphClass())
                ->where('identifiable_id', $expense->id)
                ->orderBy('id')->lockForUpdate()->get();
            $current = Expense::query()->lockForUpdate()->findOrFail($expense->id);
            if ($current->expense_date->toDateString() !== $date) {
                throw new DomainException('La fecha del gasto cambió; vuelva a confirmar la eliminación.');
            }
            if ($current->status !== ExpenseStatus::Registered || $current->funded_amount !== '0.00'
                || $current->charges()->exists() || $current->fundingCollections()->exists() || $current->children()->exists()) {
                throw new DomainException('Solo se puede eliminar un gasto registrado sin cobros, pagos ni recurrencias dependientes.');
            }

            $deleted = $delete();
            if ($deleted && ! Expense::withoutGlobalScopes()->whereKey($expense->id)->exists()) {
                foreach ($identities as $identity) {
                    $identity->delete();
                }
            }

            return $deleted;
        });
    }
}
