<?php

namespace Tests\Feature;

use App\Domain\Accounting\Services\MonthlyClosingService;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Imports\Services\FinancialFundingPaymentImportService;
use App\Domain\Imports\Services\FinancialImportService;
use App\Models\DataImport;
use App\Models\Expense;
use App\Models\ExpenseFundingPayment;
use App\Models\HistoricalExternalIdentity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FinancialFundingPaymentImportTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Expense $expense;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super_admin', 'web');
        $this->actor = User::factory()->create();
        $this->actor->assignRole('super_admin');
        $this->expense = Expense::factory()->distributed()->create(['amount' => 100, 'funded_amount' => 0, 'expense_date' => '2019-01-10', 'due_date' => '2019-01-10']);
    }

    private function row(array $overrides = []): array
    {
        return array_replace(['source' => 'ledger', 'movement_type' => 'expense_funding_payment', 'external_id' => 'one', 'expense_id' => $this->expense->id, 'amount' => '100,00', 'payment_date' => '2020-01-10', 'reference' => 'R', 'observations' => 'O'], $overrides);
    }

    private function execute(array $rows): array
    {
        $batch = DataImport::query()->create(['type' => 'financial', 'community_setting_id' => 1, 'user_id' => $this->actor->id, 'original_name' => 'payments.csv', 'path' => 'unused', 'headers' => [], 'status' => 'preview', 'total' => count($rows)]);
        foreach ($rows as $index => $row) {
            $batch->rows()->create(['number' => $index + 2, 'raw' => [], 'data' => $row]);
        }

        return app(FinancialImportService::class)->execute($batch, $this->actor);
    }

    public function test_negative_cash_full_payment_and_idempotence(): void
    {
        $result = $this->execute([$this->row()]);
        $this->assertTrue($result['committed']);
        $payment = ExpenseFundingPayment::query()->sole();
        $this->assertSame('2020-01-10', $payment->payment_date->toDateString());
        $this->assertSame($this->actor->id, $payment->created_by);
        $this->assertTrue(json_decode($payment->notes, true)['negative_cash_authorized']);
        $this->assertSame(ExpenseStatus::Paid, $this->expense->fresh()->status);
        $this->assertSame('skipped', $this->execute([$this->row()])['rows'][0]['status']);
        $this->assertSame('conflict', $this->execute([$this->row(['amount' => '99'])])['rows'][0]['status']);
        $this->assertDatabaseCount('expense_funding_payments', 1);
    }

    public function test_partial_payments_and_atomic_rollback_on_excess(): void
    {
        $result = $this->execute([$this->row(['amount' => '60']), $this->row(['external_id' => 'two', 'amount' => '41'])]);
        $this->assertFalse($result['committed']);
        $this->assertDatabaseCount('expense_funding_payments', 0);
        $this->assertSame('0.00', $this->expense->fresh()->funded_amount);
        $this->assertTrue($this->execute([$this->row(['amount' => '60']), $this->row(['external_id' => 'two', 'amount' => '40'])])['committed']);
        $this->assertSame('100.00', $this->expense->fresh()->funded_amount);
    }

    public function test_export_authorization_and_category(): void
    {
        $service = app(FinancialFundingPaymentImportService::class);
        $expense = $service->availableExpenses($this->actor)->sole();
        $this->assertTrue($expense->relationLoaded('category'));
        $this->expectException(HttpException::class);
        $service->availableExpenses(User::factory()->create());
    }

    public function test_invalid_date_and_unavailable_expense_are_rejected(): void
    {
        $this->assertFalse($this->execute([$this->row(['payment_date' => '2020-02-30'])])['committed']);
        $this->assertFalse($this->execute([$this->row(['expense_id' => 999999])])['committed']);
        $this->assertFalse($this->execute([$this->row(['payment_date' => '2999-01-01'])])['committed']);
        $this->assertDatabaseCount('expense_funding_payments', 0);
    }

    public function test_closed_payment_period_and_non_distributed_expense_are_rejected(): void
    {
        app(MonthlyClosingService::class)->closePeriod(2020, 1);
        $this->assertFalse($this->execute([$this->row()])['committed']);
        $registered = Expense::factory()->create(['amount' => 100]);
        $this->assertFalse($this->execute([$this->row(['expense_id' => $registered->id, 'payment_date' => '2020-02-10'])])['committed']);
        $this->assertDatabaseCount('expense_funding_payments', 0);
    }

    public function test_voided_payment_identity_is_a_conflict(): void
    {
        $this->assertTrue($this->execute([$this->row(['amount' => '50'])])['committed']);
        $payment = ExpenseFundingPayment::query()->sole();
        $payment->update(['is_void' => true]);
        $result = $this->execute([$this->row(['amount' => '50'])]);
        $this->assertFalse($result['committed']);
        $this->assertSame('conflict', $result['rows'][0]['status']);
        $this->assertDatabaseCount('expense_funding_payments', 1);
    }

    public function test_legacy_funding_is_preserved_when_importing_remainder(): void
    {
        $this->expense->update(['funded_amount' => 30]);
        $this->assertTrue($this->execute([$this->row(['amount' => '70'])])['committed']);
        $this->assertSame('100.00', $this->expense->fresh()->funded_amount);
        $this->assertDatabaseCount('expense_funding_payments', 2);
    }

    public function test_duplicate_identity_in_batch_rejects_all_rows(): void
    {
        $result = $this->execute([$this->row(['amount' => '40']), $this->row(['amount' => '40'])]);
        $this->assertFalse($result['committed']);
        $this->assertDatabaseCount('expense_funding_payments', 0);
        $this->assertDatabaseCount('historical_external_identities', 0);
        $this->assertSame('0.00', $this->expense->fresh()->funded_amount);
    }

    public function test_missing_payment_link_is_a_conflict_not_a_recreation(): void
    {
        $this->assertTrue($this->execute([$this->row(['amount' => '40'])])['committed']);
        $identity = HistoricalExternalIdentity::query()->sole();
        DB::table('expense_funding_payments')->delete();
        $result = $this->execute([$this->row(['amount' => '40'])]);
        $this->assertFalse($result['committed']);
        $this->assertSame('conflict', $result['rows'][0]['status']);
        $this->assertDatabaseCount('expense_funding_payments', 0);
        $this->assertSame($identity->identifiable_id, $identity->fresh()->identifiable_id);
    }

    public function test_identity_cannot_be_reused_for_another_expense(): void
    {
        $this->assertTrue($this->execute([$this->row(['amount' => '40'])])['committed']);
        $other = Expense::factory()->distributed()->create(['amount' => 100, 'funded_amount' => 0, 'expense_date' => '2019-01-10', 'due_date' => '2019-01-10']);
        $result = $this->execute([$this->row(['amount' => '40', 'expense_id' => $other->id])]);
        $this->assertFalse($result['committed']);
        $this->assertSame('conflict', $result['rows'][0]['status']);
        $this->assertDatabaseCount('expense_funding_payments', 1);
        $this->assertSame('0.00', $other->fresh()->funded_amount);
    }

    public function test_unauthorized_actor_cannot_execute_batch(): void
    {
        $batch = DataImport::query()->create(['type' => 'financial', 'community_setting_id' => 1, 'user_id' => $this->actor->id, 'original_name' => 'payments.csv', 'path' => 'unused', 'headers' => [], 'status' => 'preview', 'total' => 1]);
        $batch->rows()->create(['number' => 2, 'raw' => [], 'data' => $this->row()]);
        try {
            app(FinancialImportService::class)->execute($batch, User::factory()->create());
            $this->fail('Se esperaba denegación de acceso.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('expense_funding_payments', 0);
    }

    public function test_unauthorized_actor_cannot_create_directly(): void
    {
        try {
            DB::transaction(fn () => app(FinancialFundingPaymentImportService::class)->create($this->row(), User::factory()->create(), '1'));
            $this->fail('Se esperaba denegación de acceso.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('expense_funding_payments', 0);
    }

    public function test_inconsistent_aggregate_is_not_overwritten(): void
    {
        $this->assertTrue($this->execute([$this->row(['amount' => '40'])])['committed']);
        DB::table('expenses')->where('id', $this->expense->id)->update(['funded_amount' => 10]);
        $result = $this->execute([$this->row(['external_id' => 'two', 'amount' => '70'])]);
        $this->assertFalse($result['committed']);
        $this->assertSame('10.00', $this->expense->fresh()->funded_amount);
        $this->assertDatabaseCount('expense_funding_payments', 1);
        $this->assertSame('40.00', ExpenseFundingPayment::query()->sole()->amount);
    }

    public function test_closed_legacy_backfill_period_rolls_back_prior_row(): void
    {
        $this->expense->update(['funded_amount' => 30]);
        $other = Expense::factory()->distributed()->create(['amount' => 100, 'funded_amount' => 0, 'expense_date' => '2019-02-10', 'due_date' => '2019-02-10']);
        app(MonthlyClosingService::class)->closePeriod(2019, 1);
        $result = $this->execute([
            $this->row(['external_id' => 'first', 'expense_id' => $other->id, 'amount' => '10', 'payment_date' => '2020-02-10']),
            $this->row(['external_id' => 'legacy', 'amount' => '70', 'payment_date' => '2020-02-10']),
        ]);
        $this->assertFalse($result['committed']);
        $this->assertDatabaseCount('expense_funding_payments', 0);
        $this->assertDatabaseCount('historical_external_identities', 0);
        $this->assertSame('30.00', $this->expense->fresh()->funded_amount);
        $this->assertSame('0.00', $other->fresh()->funded_amount);
    }

    public function test_cancelled_expense_rejected(): void
    {
        $this->expense->update(['status' => ExpenseStatus::Cancelled]);
        $this->assertFalse($this->execute([$this->row()])['committed']);
        $this->assertDatabaseCount('expense_funding_payments', 0);
        $this->assertSame(ExpenseStatus::Cancelled, $this->expense->fresh()->status);
    }
}
