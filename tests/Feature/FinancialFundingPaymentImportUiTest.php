<?php

namespace Tests\Feature;

use App\Domain\Balances\Services\CashBalanceService;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Filament\Admin\Pages\Imports\ImportFinancial;
use App\Models\DataImport;
use App\Models\Expense;
use App\Models\ExpenseFundingPayment;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FinancialFundingPaymentImportUiTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('admin', 'web');
        $this->actor = User::factory()->create();
        $this->actor->assignRole('super_admin');
        $this->actingAs($this->actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Storage::fake('local');
    }

    public function test_first_screen_downloads_only_distributed_expenses_with_pending_balance(): void
    {
        $expense = Expense::factory()->distributed()->create(['title' => '=SUM(1)', 'amount' => '100.00', 'funded_amount' => '25.00', 'expense_date' => '2020-01-10']);
        Expense::factory()->registered()->create(['title' => 'No distribuido']);
        Expense::factory()->cancelled()->create(['title' => 'Cancelado']);
        Expense::factory()->paid()->create(['title' => 'Pagado', 'amount' => '100.00', 'funded_amount' => '100.00']);

        $page = Livewire::test(ImportFinancial::class)->call('selectFinancialType', 'funding_payments')
            ->assertSee('Descargar gastos disponibles para vincular')
            ->assertSee('la caja puede quedar negativa')
            ->call('downloadTemplate', 'csv')->assertFileDownloaded('plantilla-egresos-historicos.csv')
            ->call('downloadAvailableExpenses')->assertFileDownloaded('gastos-disponibles-para-vincular.csv');

        $response = $page->instance()->downloadAvailableExpenses();
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();
        $this->assertStringContainsString('expense_id,concepto,categoria,fecha_gasto,monto_total,total_pagado,saldo_pendiente', $csv);
        $this->assertStringContainsString("'=SUM(1)", $csv);
        $this->assertStringContainsString('2020-01-10,100.00,25.00,75.00', $csv);
        $this->assertStringNotContainsString('No distribuido', $csv);
        $this->assertStringNotContainsString('Cancelado', $csv);
        $this->assertStringNotContainsString('Pagado', $csv);
        $this->assertSame($expense->id, (int) explode(',', explode("\n", $csv)[1])[0]);
    }

    public function test_upload_preview_confirmation_execution_and_resume_by_expense_id(): void
    {
        $expense = Expense::factory()->distributed()->create(['amount' => '100.00', 'expense_date' => '2020-01-10']);
        $page = $this->upload($expense->id)
            ->assertSet('step', 2)->call('preview')->assertHasNoErrors()->assertSet('step', 3);
        $this->assertDatabaseCount('expense_funding_payments', 0);
        $batch = DataImport::query()->sole();
        Livewire::withQueryParams(['import' => $batch->id])->test(ImportFinancial::class)
            ->assertSet('financialType', 'funding_payments');
        $page->call('review')->call('execute')->assertHasErrors('confirmed')
            ->set('confirmed', true)->call('execute')->assertHasNoErrors()->assertSee('Creado (created)');
        $this->assertSame('completed', $batch->refresh()->status);
        $payment = ExpenseFundingPayment::query()->sole();
        $this->assertSame($expense->id, $payment->expense_id);
        $this->assertSame('2020-02-10', $payment->payment_date->toDateString());
        $this->assertSame('40.00', $expense->refresh()->funded_amount);
        $this->assertSame(ExpenseStatus::Distributed, $expense->status);
        $this->assertLessThan(0, app(CashBalanceService::class)->getAvailableCash());
        $page->call('downloadReport')->assertFileDownloaded("importacion-{$batch->id}.csv");
    }

    public function test_missing_expense_can_be_corrected_before_execution(): void
    {
        $expense = Expense::factory()->distributed()->create(['amount' => '100.00', 'expense_date' => '2020-01-10']);
        $page = $this->upload(999999)->call('preview')->assertSet('step', 3);
        $row = DataImport::query()->sole()->rows()->sole();
        $this->assertNotEmpty($row->errors);
        $page->call('editRow', $row->id)->set('editingData.expense_id', (string) $expense->id)
            ->call('saveRow')->assertHasNoErrors()->call('review')->set('confirmed', true)->call('execute')
            ->assertSee('Creado (created)');
        $this->assertSame($expense->id, ExpenseFundingPayment::query()->sole()->expense_id);
    }

    public function test_revoked_role_blocks_download_and_execution(): void
    {
        $initial = Livewire::test(ImportFinancial::class)->call('selectFinancialType', 'funding_payments');
        $expense = Expense::factory()->distributed()->create(['amount' => '100.00', 'expense_date' => '2020-01-10']);
        $page = $this->upload($expense->id)->call('preview')->call('review')->set('confirmed', true);
        $this->actor->syncRoles(['admin']);
        $initial->call('downloadAvailableExpenses')->assertForbidden();
        $page->call('execute')->assertForbidden();
        $this->assertDatabaseCount('expense_funding_payments', 0);
    }

    public function test_reimport_skips_same_payment_and_conflict_is_not_automatically_retried(): void
    {
        $expense = Expense::factory()->distributed()->create(['amount' => '40.00', 'expense_date' => '2020-01-10']);
        $this->upload($expense->id)->call('preview')->call('review')->set('confirmed', true)
            ->call('execute')->assertSee('Creado (created)');
        $this->upload($expense->id)->call('preview')->call('review')->set('confirmed', true)
            ->call('execute')->assertSee('Omitido (skipped)');
        $page = $this->upload($expense->id, '41.00')->call('preview')->call('review')->set('confirmed', true)
            ->call('execute')->assertSee('Conflicto (conflict)')->assertDontSee('Reintentar filas fallidas');
        $batch = DataImport::query()->latest('id')->firstOrFail();
        $page->call('downloadReport', true)->assertFileDownloaded("importacion-{$batch->id}-errores.csv")
            ->set('confirmed', true)->call('retryFailed')->assertForbidden();
        $this->assertDatabaseCount('expense_funding_payments', 1);
    }

    public function test_expense_id_mapping_is_required_and_download_is_limited_to_first_screen(): void
    {
        $expense = Expense::factory()->distributed()->create(['amount' => '100.00', 'expense_date' => '2020-01-10']);
        $page = $this->upload($expense->id)->set('mapping.expense_id', '')->call('preview')->assertHasErrors('mapping');
        $page->call('downloadAvailableExpenses')->assertForbidden();
        $this->assertDatabaseCount('expense_funding_payments', 0);
    }

    private function upload(int $expenseId, string $amount = '40.00'): Testable
    {
        $csv = "source,movement_type,external_id,expense_id,amount,payment_date,reference,observations\nledger,expense_funding_payment,P1,{$expenseId},{$amount},2020-02-10,REC-1,Pago histórico\n";

        return Livewire::test(ImportFinancial::class)->call('selectFinancialType', 'funding_payments')
            ->set('file', UploadedFile::fake()->createWithContent('egresos.csv', $csv))
            ->call('uploadFile')->assertHasNoErrors();
    }
}
