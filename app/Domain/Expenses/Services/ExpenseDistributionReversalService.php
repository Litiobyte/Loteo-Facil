<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Accounting\Services\HistoricalPeriodGuard;
use App\Domain\Accounting\Services\MonthlyClosingService;
use App\Domain\Charges\Enums\ChargeStatus;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\HistoricalExternalIdentity;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ExpenseDistributionReversalService
{
    public function __construct(
        private readonly HistoricalPeriodGuard $periodGuard,
        private readonly MonthlyClosingService $closingService,
    ) {}

    public function reverseDistribution(Expense $expense, ?int $userId = null): void
    {
        DB::transaction(function () use ($expense, $userId): void {
            $lockedExpense = Expense::query()->lockForUpdate()->findOrFail($expense->getKey());

            if ($lockedExpense->status !== ExpenseStatus::Distributed) {
                throw new DomainException('Solo se puede revertir un gasto distribuido.');
            }

            $this->assertNotHistorical($lockedExpense);
            if ($lockedExpense->historical_distribution_blocked) {
                throw new DomainException('Las distribuciones históricas no se revierten destructivamente.');
            }

            if ((float) $lockedExpense->funded_amount > 0 || $lockedExpense->fundingCollections()->exists()) {
                throw new DomainException('No se puede revertir un gasto con egresos de caja registrados.');
            }

            $this->periodGuard->lockAndValidate($lockedExpense->expense_date);
            if ($lockedExpense->distributed_at !== null) {
                $this->periodGuard->lockAndValidate($lockedExpense->distributed_at);
            }

            $charges = $lockedExpense->charges()->orderBy('id')->lockForUpdate()->get();

            if ($charges->isEmpty()) {
                throw new DomainException('El gasto no tiene cobros para revertir.');
            }

            foreach ($charges as $charge) {
                $this->assertNotHistorical($charge);
                if ($charge->charge_type !== 'distribution' || $charge->status !== ChargeStatus::Pending
                    || (float) $charge->paid_amount > 0 || $charge->allocations()->exists()) {
                    throw new DomainException('Solo se pueden retirar cobros pendientes sin pagos ni asignaciones.');
                }

                if ($charge->sourceLinks()->exists() || $charge->consolidationLinks()->exists()) {
                    throw new DomainException('No se pueden revertir cobros vinculados a una consolidación.');
                }

                $charge->setRelation('expense', $lockedExpense);
                $this->periodGuard->lockAndValidate($this->closingService->chargeImputationDate($charge));
            }

            foreach ($charges as $charge) {
                $charge->delete();
            }

            $audit = 'Distribución revertida el '.now()->toDateTimeString()
                .' por usuario '.($userId ?? 'sistema').'; cobros retirados: '.$charges->pluck('id')->implode(', ').'.';

            // La transición inversa solo se permite aquí, después de validar y retirar todos los cobros.
            Expense::query()->whereKey($lockedExpense->id)->update([
                'status' => ExpenseStatus::Registered,
                'distributed_at' => null,
                'notes' => trim(($lockedExpense->notes ?? '')."\n".$audit),
                'updated_at' => now(),
            ]);
        }, 3);

        $expense->refresh();
    }

    private function assertNotHistorical(Model $model): void
    {
        if (HistoricalExternalIdentity::query()
            ->where('identifiable_type', $model->getMorphClass())
            ->where('identifiable_id', $model->getKey())
            ->exists()) {
            throw new DomainException('Los movimientos importados requieren una corrección histórica auditada; no se pueden revertir destructivamente.');
        }
    }
}
