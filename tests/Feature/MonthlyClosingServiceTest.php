<?php

namespace Tests\Feature;

use App\Domain\Accounting\Enums\AccountingPeriodStatus;
use App\Domain\Accounting\Services\MonthlyClosingService;
use App\Domain\Charges\Enums\ChargeStatus;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Domain\Collections\Services\CollectionApplicationService;
use App\Models\AccountingPeriod;
use App\Models\Collection;
use App\Models\CollectionAllocation;
use App\Models\Expense;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MonthlyClosingServiceTest extends TestCase
{
    use RefreshDatabase;

    private MonthlyClosingService $service;

    private Propietario $propietario;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(MonthlyClosingService::class);
        $this->propietario = Propietario::factory()->create();
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @throws DomainException
     */
    public function test_can_close_open_period_and_generate_folio_with_snapshot(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-10 12:00:00'));

        $targetDate = now()->startOfMonth()->addDays(5);

        PartnerCharge::factory()->create([
            'propietario_id' => $this->propietario->id,
            'expense_id' => Expense::factory()->distributed()->create(['expense_date' => '2026-08-01', 'due_date' => '2026-08-03'])->id,
            'amount' => 120000,
            'paid_amount' => 0,
            'remaining_amount' => 120000,
            'status' => ChargeStatus::Pending,
            'due_date' => $targetDate->copy()->subDays(3)->toDateString(),
            'created_at' => $targetDate,
            'updated_at' => $targetDate,
        ]);

        Collection::factory()->create([
            'propietario_id' => $this->propietario->id,
            'amount' => 60000,
            'applied_amount' => 0,
            'unapplied_amount' => 60000,
            'collection_date' => $targetDate->toDateString(),
            'status' => CollectionStatus::PendingApplication,
            'created_by' => $this->user->id,
        ]);

        $closed = $this->service->closePeriod((int) $targetDate->format('Y'), (int) $targetDate->format('m'), $this->user->id);

        $this->assertSame(AccountingPeriodStatus::Closed, $closed->status);
        $this->assertNotNull($closed->closed_at);
        $this->assertNotNull($closed->close_folio);
        $this->assertMatchesRegularExpression('/^CIERRE-\d{6}-\d{4}$/', (string) $closed->close_folio);
        $this->assertNotNull($closed->snapshot);
        $this->assertEquals(240000.0, (float) $closed->snapshot->total_charges);
        $this->assertEquals(60000.0, (float) $closed->snapshot->total_collections);
    }

    /**
     * @throws DomainException
     */
    public function test_payment_is_recognized_in_month_of_payment_not_charge_month(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));

        $previousMonth = now()->subMonthNoOverflow()->startOfMonth()->addDays(2);
        $currentMonth = today();

        $charge = PartnerCharge::factory()->create([
            'propietario_id' => $this->propietario->id,
            'expense_id' => Expense::factory()->distributed()->create([
                'expense_date' => $previousMonth->copy()->startOfMonth(),
                'due_date' => $previousMonth,
            ])->id,
            'amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
            'status' => ChargeStatus::Pending,
            'created_at' => $previousMonth,
            'updated_at' => $previousMonth,
        ]);

        $payment = Collection::factory()->create([
            'propietario_id' => $this->propietario->id,
            'amount' => 100000,
            'applied_amount' => 0,
            'unapplied_amount' => 100000,
            'collection_date' => $currentMonth->toDateString(),
            'created_by' => $this->user->id,
        ]);

        $this->actingAs($this->user);
        app(CollectionApplicationService::class)->applyCollectionManually($payment, [
            ['charge_id' => $charge->id, 'amount' => 100000],
        ]);

        $closedCurrent = $this->service->closePeriod((int) $currentMonth->format('Y'), (int) $currentMonth->format('m'), $this->user->id);

        $this->assertNotNull($closedCurrent->snapshot);
        $this->assertEquals(0.0, (float) $closedCurrent->snapshot->total_charges);
        $this->assertEquals(100000.0, (float) $closedCurrent->snapshot->total_collections);
        $this->assertEquals(100000.0, (float) $closedCurrent->snapshot->total_allocations);
    }

    public function test_reopen_requires_reason_and_reopens_closed_period(): void
    {
        $period = AccountingPeriod::factory()->closed($this->user)->create([
            'year' => (int) now()->format('Y'),
            'month' => (int) now()->format('m'),
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Debe indicar un motivo');
        $this->service->reopenPeriod($period, '  ', $this->user->id);
    }

    public function test_can_reopen_closed_period_with_reason(): void
    {
        $period = AccountingPeriod::factory()->closed($this->user)->create([
            'year' => (int) now()->format('Y'),
            'month' => (int) now()->format('m'),
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
        ]);

        $reopened = $this->service->reopenPeriod($period, 'Ajuste por correccion documental', $this->user->id);

        $this->assertSame(AccountingPeriodStatus::Open, $reopened->status);
        $this->assertSame('Ajuste por correccion documental', $reopened->reopen_reason);
        $this->assertNotNull($reopened->reopened_at);
    }

    /**
     * @throws DomainException
     */
    public function test_cannot_close_period_twice(): void
    {
        $targetDate = now()->startOfMonth();

        $period = $this->service->closePeriod((int) $targetDate->format('Y'), (int) $targetDate->format('m'), $this->user->id);

        $this->assertSame(AccountingPeriodStatus::Closed, $period->status);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('ya está cerrado');

        $this->service->closePeriod((int) $targetDate->format('Y'), (int) $targetDate->format('m'), $this->user->id);
    }

    /**
     * @throws DomainException
     */
    public function test_export_csv_contains_folio_and_rows(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));

        $targetDate = today();

        PartnerCharge::factory()->create([
            'propietario_id' => $this->propietario->id,
            'amount' => 20000,
            'expense_id' => Expense::factory()->distributed()->create([
                'expense_date' => $targetDate->copy()->startOfMonth(),
                'due_date' => $targetDate,
            ])->id,
            'paid_amount' => 0,
            'remaining_amount' => 20000,
            'status' => ChargeStatus::Pending,
            'created_at' => $targetDate,
            'updated_at' => $targetDate,
        ]);

        $payment = Collection::factory()->create([
            'propietario_id' => $this->propietario->id,
            'amount' => 5000,
            'applied_amount' => 0,
            'unapplied_amount' => 5000,
            'collection_date' => $targetDate->toDateString(),
            'created_by' => $this->user->id,
        ]);

        $this->actingAs($this->user);
        $allocation = app(CollectionApplicationService::class)->applyCollectionAutomatically($payment)->first();
        $this->assertNotNull($allocation);
        $this->assertSame(1, CollectionAllocation::query()->count());

        $period = $this->service->closePeriod((int) $targetDate->format('Y'), (int) $targetDate->format('m'), $this->user->id);
        $response = $this->service->exportClosedPeriodCsv($period);

        ob_start();
        $response->sendContent();
        $content = (string) ob_get_clean();

        $this->assertStringContainsString('Folio,Periodo,"Tipo movimiento"', $content);
        $this->assertStringContainsString((string) $period->close_folio, $content);
        $this->assertStringContainsString('Cobro emitido', $content);
        $this->assertStringContainsString('Recaudacion recibido', $content);
    }

    public function test_export_consolidation_is_informational_without_duplicate_debit(): void
    {
        $expense = Expense::factory()->distributed()->create(['expense_date' => '2026-10-01', 'due_date' => '2026-10-05']);
        $source = PartnerCharge::factory()->create([
            'propietario_id' => $this->propietario->id,
            'expense_id' => $expense->id,
            'amount' => 1000,
            'paid_amount' => 0,
            'due_date' => '2026-10-05',
            'created_at' => '2026-10-01',
        ]);
        $closed = $this->service->closePeriod(2026, 10, $this->user->id);
        ob_start();
        $this->service->exportClosedPeriodCsv($closed)->sendContent();
        $content = (string) ob_get_clean();
        $rows = array_map(fn (string $line): array => str_getcsv($line), array_filter(explode("\n", trim($content))));
        $informational = collect($rows)->first(fn (array $row): bool => ($row[2] ?? '') === 'Consolidación de saldo');
        $original = collect($rows)->first(fn (array $row): bool => ($row[2] ?? '') === 'Cobro emitido');
        $this->assertNotNull($informational);
        $this->assertStringContainsString('Origen #'.$source->id.': 1000', $informational[5]);
        $this->assertEquals(0, (float) $informational[6]);
        $this->assertEquals(1000, (float) $original[6]);
        $this->assertSame('1000.00', $source->fresh()->amount);
    }

    /**
     * @throws DomainException
     */
    public function test_cannot_register_payment_in_closed_period(): void
    {
        $closedDate = now()->subMonthNoOverflow()->startOfMonth()->addDays(5);

        $this->service->closePeriod((int) $closedDate->format('Y'), (int) $closedDate->format('m'), $this->user->id);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('período contable cerrado');

        Collection::query()->create([
            'propietario_id' => $this->propietario->id,
            'amount' => 15000,
            'applied_amount' => 0,
            'unapplied_amount' => 15000,
            'collection_date' => $closedDate->toDateString(),
            'collection_method' => 'transferencia',
            'status' => CollectionStatus::PendingApplication,
            'created_by' => $this->user->id,
        ]);
    }
}
