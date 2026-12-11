<?php

namespace Tests\Feature;

use App\Domain\Expenses\Enums\ExpenseDistributionType;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Services\ChargeGenerationService;
use App\Domain\Expenses\Services\ExpenseDistributionService;
use App\Models\Expense;
use App\Models\Lote;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseDistributionRulesTest extends TestCase
{
    use RefreshDatabase;

    private ChargeGenerationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new ChargeGenerationService(new ExpenseDistributionService);
    }

    public function test_manual_distribution_creates_exact_charges_and_keeps_an_auditable_snapshot(): void
    {
        $owners = Propietario::factory()->count(2)->create();
        $expense = Expense::factory()->create([
            'amount' => '100.00',
            'distribution_type' => ExpenseDistributionType::Manual,
            'manual_distribution' => [
                ['propietario_id' => $owners[0]->id, 'amount' => '60.00'],
                ['propietario_id' => $owners[1]->id, 'amount' => '40.00'],
            ],
        ]);

        $charges = $this->service->generateChargesFromExpense($expense);

        $this->assertSame($owners->modelKeys(), $charges->pluck('propietario_id')->all());
        $this->assertSame(['60.00', '40.00'], $charges->pluck('amount')->all());
        $this->assertSame(['60.00', '40.00'], $charges->pluck('percentage_applied')->all());
        $this->assertSame(ExpenseDistributionType::Manual, $charges[0]->calculation_type);
        $this->assertSame('manual_exact', $charges[0]->distribution_snapshot['rounding']);
        $this->assertSame('100.00', $charges[0]->distribution_snapshot['total_base']);
        $this->assertSame(ExpenseStatus::Distributed, $expense->fresh()->status);
    }

    public function test_manual_distribution_rejects_a_total_that_does_not_match_the_expense(): void
    {
        $owners = Propietario::factory()->count(2)->create();
        $expense = Expense::factory()->create([
            'amount' => '100.00',
            'distribution_type' => ExpenseDistributionType::Manual,
            'manual_distribution' => [
                ['propietario_id' => $owners[0]->id, 'amount' => '70.00'],
                ['propietario_id' => $owners[1]->id, 'amount' => '40.00'],
            ],
        ]);

        try {
            $this->service->generateChargesFromExpense($expense);
            $this->fail('Debe rechazar una distribución manual cuya suma no coincide con el gasto.');
        } catch (DomainException $exception) {
            $this->assertSame('La suma de la distribución personalizada debe coincidir exactamente con el monto del gasto.', $exception->getMessage());
        }

        $this->assertSame(0, PartnerCharge::query()->count());
        $this->assertSame(ExpenseStatus::Registered, $expense->fresh()->status);
        $this->assertNull($expense->fresh()->distributed_at);
    }

    public function test_manual_distribution_rejects_inactive_owners(): void
    {
        $active = Propietario::factory()->create();
        $inactive = Propietario::factory()->inactive()->create();
        $expense = Expense::factory()->create([
            'amount' => '100.00',
            'distribution_type' => ExpenseDistributionType::Manual,
            'manual_distribution' => [
                ['propietario_id' => $active->id, 'amount' => '50.00'],
                ['propietario_id' => $inactive->id, 'amount' => '50.00'],
            ],
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('La distribución personalizada solo permite socios activos.');

        $this->service->generateChargesFromExpense($expense);
    }

    public function test_manual_distribution_rejects_duplicate_owners(): void
    {
        $owner = Propietario::factory()->create();
        $expense = Expense::factory()->create([
            'amount' => '100.00',
            'distribution_type' => ExpenseDistributionType::Manual,
            'manual_distribution' => [
                ['propietario_id' => $owner->id, 'amount' => '50.00'],
                ['propietario_id' => $owner->id, 'amount' => '50.00'],
            ],
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('No se puede repetir un socio en la distribución personalizada.');

        $this->service->generateChargesFromExpense($expense);
    }

    public function test_inactive_owners_are_excluded_from_automatic_distribution_even_with_active_lots(): void
    {
        $active = Propietario::factory()->create();
        $inactive = Propietario::factory()->inactive()->create();

        foreach ([$active, $inactive] as $owner) {
            $owner->lotes()->attach(Lote::factory()->create(['metros_cuadrados' => 10000]), [
                'assigned_at' => today(),
                'status' => 'active',
            ]);
        }

        $expense = Expense::factory()->create([
            'amount' => '100.00',
            'distribution_type' => ExpenseDistributionType::EqualByPartner,
        ]);

        $charges = $this->service->generateChargesFromExpense($expense);

        $this->assertSame([$active->id], $charges->pluck('propietario_id')->all());
        $this->assertSame(['100.00'], $charges->pluck('amount')->all());
    }
}
