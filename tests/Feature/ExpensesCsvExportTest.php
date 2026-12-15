<?php

namespace Tests\Feature;

use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Filament\Admin\Resources\ExpenseResource;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ListExpenses;
use App\Models\Expense;
use App\Models\Supplier;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpensesCsvExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_csv_contains_expense_data_and_escapes_formulas(): void
    {
        $expense = Expense::factory()
            ->for(Supplier::factory()->create(['name' => 'Proveedor Exportación']))
            ->create([
                'title' => 'Mantención de caminos',
                'description' => '=HIPERVINCULO(A1)',
                'notes' => 'Nota de prueba',
                'amount' => 150000,
                'funded_amount' => 50000,
                'status' => ExpenseStatus::Distributed,
            ]);
        $registered = Expense::factory()->registered()->create(['title' => 'Gasto registrado']);

        $query = ExpenseResource::getEloquentQuery();
        $content = $this->streamCsv($query);

        $this->assertSame("\xEF\xBB\xBF", substr($content, 0, 3));
        $rows = $this->csvRows($content);
        $this->assertSame([
            'ID', 'Titulo', 'Categoria', 'Proveedor', 'Monto', 'Fecha gasto', 'Vencimiento',
            'Mensual', 'Distribucion', 'Estado', 'Pagado desde caja', 'Saldo por pagar',
            'Pagado el', 'Distribuido el', 'Cobros generados', 'Descripcion', 'Notas',
        ], $rows[0]);

        $expenseRow = $rows[1];
        $this->assertSame((string) $expense->id, $expenseRow[0]);
        $this->assertSame('Mantención de caminos', $expenseRow[1]);
        $this->assertSame('Proveedor Exportación', $expenseRow[3]);
        $this->assertSame('150000,00', $expenseRow[4]);
        $this->assertSame('Distribuido', $expenseRow[9]);
        $this->assertSame('50000,00', $expenseRow[10]);
        $this->assertSame('100000,00', $expenseRow[11]);
        $this->assertSame("'=HIPERVINCULO(A1)", $expenseRow[15]);

        $registeredRow = $rows[2];
        $this->assertSame((string) $registered->id, $registeredRow[0]);
        $this->assertSame('Registrado', $registeredRow[9]);
    }

    public function test_admin_can_download_csv_from_expenses_page(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Expense::factory()->count(2)->create();

        Livewire::test(ListExpenses::class)
            ->assertActionVisible('export_csv')
            ->callAction('export_csv')
            ->assertFileDownloaded();
    }

    /**
     * @param  Builder<Expense>  $query
     */
    private function streamCsv(Builder $query): string
    {
        $response = ExpenseResource::exportExpensesCsv($query);

        return TestResponse::fromBaseResponse($response)->streamedContent();
    }

    /**
     * @return list<list<string>>
     */
    private function csvRows(string $content): array
    {
        $rows = [];
        $handle = fopen('php://temp', 'r+b');
        fwrite($handle, substr($content, 3));
        rewind($handle);

        while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }
}
