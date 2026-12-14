<?php

namespace App\Domain\Expenses\Services;

use App\Domain\Accounting\Services\HistoricalPeriodGuard;
use App\Domain\Accounting\Services\MonthlyClosingService;
use App\Domain\Charges\Enums\ChargeStatus;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\HistoricalExternalIdentity;
use App\Models\PartnerCharge;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ExpenseDistributionReversalService
{
    public function __construct(
        private readonly HistoricalPeriodGuard $periodGuard,
        private readonly MonthlyClosingService $closingService,
    ) {}

    /**
     * @param  bool  $forceHistorical  Solo super administrador: revierte como corrección histórica
     *                                 auditada cobros vinculados a una importación. Las demás
     *                                 protecciones financieras y de períodos siguen aplicando.
     */
    public function reverseDistribution(Expense $expense, ?int $userId = null, bool $forceHistorical = false): void
    {
        DB::transaction(function () use ($expense, $userId, $forceHistorical): void {
            $lockedExpense = Expense::query()->lockForUpdate()->findOrFail($expense->getKey());

            if ($lockedExpense->status !== ExpenseStatus::Distributed) {
                throw new DomainException('Solo se puede revertir un gasto distribuido.');
            }

            if (! $forceHistorical) {
                $this->assertNotHistorical($lockedExpense);
                if ($lockedExpense->historical_distribution_blocked) {
                    throw new DomainException('Las distribuciones históricas no se revierten destructivamente.');
                }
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
                if (! $forceHistorical) {
                    $this->assertNotHistorical($charge);
                }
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

            $historicalChargeIdentities = collect();
            if ($forceHistorical) {
                $historicalChargeIdentities = HistoricalExternalIdentity::query()
                    ->where('identifiable_type', (new PartnerCharge)->getMorphClass())
                    ->whereIn('identifiable_id', $charges->pluck('id'))
                    ->orderBy('id')
                    ->get();
            }

            foreach ($charges as $charge) {
                $charge->delete();
            }

            if ($forceHistorical) {
                $historicalChargeIdentities->each->delete();
            }

            $audit = ($forceHistorical ? 'Corrección histórica auditada' : 'Distribución revertida').' el '.now()->toDateTimeString()
                .' por usuario '.($userId ?? 'sistema')
                .($forceHistorical ? ' (super administrador; movimientos importados)' : '')
                .'; cobros retirados: '.$charges->pluck('id')->implode(', ')
                .($forceHistorical && $historicalChargeIdentities->isNotEmpty()
                    ? '; identidades históricas retiradas: '.$historicalChargeIdentities->pluck('id')->implode(', ')
                    : '').'.';

            // Para notas JSON (evidencia de importación) la auditoría va dentro del documento;
            // concatenar texto plano rompería la evidencia que exige la distribución histórica.
            $evidence = json_decode((string) ($lockedExpense->notes ?? ''), true);
            $notes = is_array($evidence)
                ? json_encode($this->appendReversalAudit($evidence, $audit), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                : trim((string) ($lockedExpense->notes ?? '')."\n".$audit);

            // La transición inversa solo se permite aquí, después de validar y retirar todos los cobros.
            Expense::query()->whereKey($lockedExpense->id)->update([
                'status' => ExpenseStatus::Registered,
                'distributed_at' => null,
                'notes' => $notes,
                'updated_at' => now(),
            ]);
        }, 3);

        $expense->refresh();
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @return array<string, mixed>
     */
    private function appendReversalAudit(array $evidence, string $audit): array
    {
        $existing = $evidence['reversal_audit'] ?? null;
        $audits = match (true) {
            is_array($existing) => $existing,
            is_string($existing) && $existing !== '' => [$existing],
            default => [],
        };
        $audits[] = $audit;
        $evidence['reversal_audit'] = $audits;

        return $evidence;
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
