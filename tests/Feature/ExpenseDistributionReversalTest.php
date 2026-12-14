<?php

namespace Tests\Feature;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Domain\Expenses\Enums\ExpenseDistributionType;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Services\ChargeGenerationService;
use App\Domain\Expenses\Services\ExpenseDistributionReversalService;
use App\Models\AccountingPeriod;
use App\Models\Collection;
use App\Models\CollectionAllocation;
use App\Models\Expense;
use App\Models\ExpenseFundingPayment;
use App\Models\HistoricalExternalIdentity;
use App\Models\Lote;
use App\Models\PartnerCharge;
use App\Models\PartnerChargeConsolidationLink;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ExpenseDistributionReversalTest extends TestCase
{
    use RefreshDatabase;

    public function test_reversal_removes_only_its_charges_and_allows_editing_and_redistribution(): void
    {
        $expense = Expense::factory()->distributed()->create([
            'notes' => 'Nota original', 'distribution_type' => ExpenseDistributionType::EqualByPartner,
        ]);
        $charges = PartnerCharge::factory()->count(2)->for($expense)->create();
        $unrelated = PartnerCharge::factory()->create();

        app(ExpenseDistributionReversalService::class)->reverseDistribution($expense);

        $this->assertSame(ExpenseStatus::Registered, $expense->status);
        $this->assertNull($expense->distributed_at);
        $this->assertStringContainsString('Nota original', $expense->notes);
        $this->assertStringContainsString('cobros retirados: '.$charges->pluck('id')->implode(', '), $expense->notes);
        $this->assertSame(0, $expense->charges()->count());
        $this->assertModelExists($unrelated);

        $expense->update(['title' => 'Gasto corregido']);
        $owner = $charges->first()->propietario;
        $owner->lotes()->attach(Lote::factory()->create(), ['assigned_at' => now(), 'status' => 'active']);
        app(ChargeGenerationService::class)->generateChargesFromExpense($expense);
        $this->assertSame(ExpenseStatus::Distributed, $expense->fresh()->status);
        $this->assertSame(1, $expense->charges()->count());
    }

    public function test_reversed_expense_can_be_deleted(): void
    {
        $charge = PartnerCharge::factory()->create();
        $expense = $charge->expense;
        app(ExpenseDistributionReversalService::class)->reverseDistribution($expense);
        $expense->delete();
        $this->assertModelMissing($expense);
        $this->assertModelMissing($charge);
    }

    #[DataProvider('blockedCases')]
    public function test_rejects_unsafe_reversals_without_changing_records(string $case): void
    {
        $expense = Expense::factory()->distributed()->create([
            'expense_date' => '2026-01-10', 'due_date' => '2026-02-10',
            'distributed_at' => '2026-03-10',
        ]);
        $charge = PartnerCharge::factory()->for($expense)->create([
            'amount' => 1000, 'paid_amount' => 0, 'created_at' => '2026-03-10',
            'imputation_date' => $case === 'closed_imputation' ? '2026-04-10' : null,
        ]);
        $other = PartnerCharge::factory()->for($expense)->create();

        match ($case) {
            'partial' => $charge->update(['paid_amount' => 1, 'status' => ChargeStatus::Partial]),
            'paid' => $charge->update(['paid_amount' => 1000, 'status' => ChargeStatus::Paid]),
            'consolidated' => $charge->update(['status' => ChargeStatus::Consolidated]),
            'allocation' => CollectionAllocation::factory()->create([
                'partner_charge_id' => $charge->id,
                'collection_id' => Collection::factory()->create([
                    'propietario_id' => $charge->propietario_id, 'amount' => 1000,
                    'applied_amount' => 0, 'unapplied_amount' => 1000,
                ])->id,
                'amount' => 1,
            ]),
            'link' => PartnerChargeConsolidationLink::query()->create([
                'source_charge_id' => $charge->id, 'consolidated_charge_id' => $other->id,
                'transferred_amount' => 1000,
            ]),
            'funded' => $expense->update(['funded_amount' => 1]),
            'funding_record' => ExpenseFundingPayment::factory()->create(['expense_id' => $expense->id, 'amount' => 1]),
            'closed_expense' => $this->closeMonth(1),
            'closed_charge' => $this->closeMonth(2),
            'closed_distribution' => $this->closeMonth(3),
            'closed_imputation' => $this->closeMonth(4),
            'registered' => Expense::query()->whereKey($expense->id)->update(['status' => ExpenseStatus::Registered]),
        };
        $before = $expense->fresh()->getAttributes();

        try {
            app(ExpenseDistributionReversalService::class)->reverseDistribution($expense);
            $this->fail('Se permitió una reversión insegura.');
        } catch (DomainException) {
            $this->assertSame($before, $expense->fresh()->getAttributes());
            $this->assertModelExists($charge);
            $this->assertModelExists($other);
        }
    }

    public static function blockedCases(): array
    {
        return array_map(fn (string $case): array => [$case], [
            'partial', 'paid', 'consolidated', 'allocation', 'link', 'funded', 'funding_record',
            'closed_expense', 'closed_charge', 'closed_distribution', 'closed_imputation', 'registered',
        ]);
    }

    public function test_rechecks_stale_instances_and_rejects_repeated_reversal(): void
    {
        $charge = PartnerCharge::factory()->create();
        $expense = $charge->expense;
        $stale = $expense->fresh();
        app(ExpenseDistributionReversalService::class)->reverseDistribution($expense);
        $this->expectException(DomainException::class);
        app(ExpenseDistributionReversalService::class)->reverseDistribution($stale);
    }

    public function test_expense_without_charges_cannot_be_reversed(): void
    {
        $expense = Expense::factory()->distributed()->create();
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('El gasto no tiene cobros para revertir.');
        app(ExpenseDistributionReversalService::class)->reverseDistribution($expense);
    }

    #[DataProvider('historicalTargets')]
    public function test_historical_identities_and_evidence_are_preserved(bool $identifyExpense): void
    {
        $expense = Expense::factory()->distributed()->create(['notes' => '{"evidence_status":"documented"}']);
        $charge = PartnerCharge::factory()->for($expense)->create();
        $target = $identifyExpense ? $expense : $charge;
        $identity = HistoricalExternalIdentity::query()->create([
            'community_scope' => 'default', 'source' => 'test', 'movement_type' => $identifyExpense ? 'expense' : 'expense_charge',
            'external_id' => 'original', 'identifiable_type' => $target->getMorphClass(), 'identifiable_id' => $target->id,
        ]);

        try {
            app(ExpenseDistributionReversalService::class)->reverseDistribution($expense);
            $this->fail('Se permitió borrar un movimiento histórico.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('corrección histórica auditada', $exception->getMessage());
            $this->assertSame('{"evidence_status":"documented"}', $expense->fresh()->notes);
            $this->assertSame(ExpenseStatus::Distributed, $expense->fresh()->status);
            $this->assertModelExists($charge);
            $this->assertModelExists($identity);
        }
    }

    public static function historicalTargets(): array
    {
        return [[true], [false]];
    }

    public function test_force_reversal_removes_historical_charges_and_their_identities(): void
    {
        $expense = Expense::factory()->distributed()->create([
            'notes' => '{"evidence_status":"documented"}', 'historical_distribution_blocked' => true,
        ]);
        $charges = PartnerCharge::factory()->count(2)->for($expense)->create();
        $expenseIdentity = HistoricalExternalIdentity::query()->create([
            'community_scope' => 'default', 'source' => 'test', 'movement_type' => 'expense',
            'external_id' => 'original', 'identifiable_type' => $expense->getMorphClass(), 'identifiable_id' => $expense->id,
        ]);
        $chargeIdentities = $charges->map(fn (PartnerCharge $charge) => HistoricalExternalIdentity::query()->create([
            'community_scope' => 'default', 'source' => 'test', 'movement_type' => 'expense_charge',
            'external_id' => 'charge-'.$charge->id, 'identifiable_type' => $charge->getMorphClass(), 'identifiable_id' => $charge->id,
        ]));

        app(ExpenseDistributionReversalService::class)->reverseDistribution($expense, 7, true);

        $fresh = $expense->fresh();
        $this->assertSame(ExpenseStatus::Registered, $fresh->status);
        $this->assertNull($fresh->distributed_at);
        $this->assertSame(0, $fresh->charges()->count());
        $this->assertModelExists($expenseIdentity);
        $chargeIdentities->each(fn ($identity) => $this->assertModelMissing($identity));
        $evidence = json_decode((string) $fresh->notes, true);
        $this->assertIsArray($evidence);
        $this->assertSame('documented', $evidence['evidence_status']);
        $this->assertCount(1, $evidence['reversal_audit']);
        $this->assertStringContainsString('Corrección histórica auditada', $evidence['reversal_audit'][0]);
        $this->assertStringContainsString('cobros retirados: '.$charges->pluck('id')->implode(', '), $evidence['reversal_audit'][0]);
        $this->assertStringContainsString('identidades históricas retiradas: '.$chargeIdentities->pluck('id')->implode(', '), $evidence['reversal_audit'][0]);
    }

    public function test_force_reversal_still_rejects_paid_charges_and_keeps_data_intact(): void
    {
        $expense = Expense::factory()->distributed()->create();
        $charge = PartnerCharge::factory()->for($expense)->create(['paid_amount' => 1]);
        $identity = HistoricalExternalIdentity::query()->create([
            'community_scope' => 'default', 'source' => 'test', 'movement_type' => 'expense_charge',
            'external_id' => 'original', 'identifiable_type' => $charge->getMorphClass(), 'identifiable_id' => $charge->id,
        ]);
        $before = $expense->fresh()->getAttributes();

        try {
            app(ExpenseDistributionReversalService::class)->reverseDistribution($expense, 7, true);
            $this->fail('Se permitió una reversión forzada insegura.');
        } catch (DomainException) {
            $this->assertSame($before, $expense->fresh()->getAttributes());
            $this->assertModelExists($charge);
            $this->assertModelExists($identity);
        }
    }

    public function test_deletion_failure_rolls_back_all_changes(): void
    {
        $expense = Expense::factory()->distributed()->create();
        $charges = PartnerCharge::factory()->count(2)->for($expense)->create();
        PartnerCharge::deleting(function (PartnerCharge $charge) use ($charges): void {
            if ($charge->id === $charges->last()->id) {
                throw new RuntimeException('Fallo de prueba');
            }
        });

        try {
            app(ExpenseDistributionReversalService::class)->reverseDistribution($expense);
            $this->fail('Se esperaba un fallo al eliminar.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Fallo de prueba', $exception->getMessage());
            $this->assertSame(2, $expense->charges()->count());
            $this->assertSame(ExpenseStatus::Distributed, $expense->fresh()->status);
        }
    }

    private function closeMonth(int $month): void
    {
        $start = now()->setDate(2026, $month, 1);
        AccountingPeriod::factory()->closed()->create([
            'year' => 2026, 'month' => $month, 'period_start' => $start,
            'period_end' => $start->copy()->endOfMonth(),
        ]);
    }
}
