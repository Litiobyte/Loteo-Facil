<?php

namespace Tests\Feature;

use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ListExpenses;
use App\Filament\Admin\Widgets\ExpensesOverviewWidget;
use App\Models\Expense;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpensesListOverviewTest extends TestCase
{
    use RefreshDatabase;

    private Expense $currentRegistered;

    private Expense $currentPartial;

    private Expense $previousPaid;

    private Expense $futureRegistered;

    private Expense $currentCancelled;

    private Expense $currentMonthly;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $currentMonthStart = now()->startOfMonth()->toDateString();
        $previousMonthStart = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $futureMonthStart = now()->addMonthNoOverflow()->startOfMonth()->toDateString();

        $this->currentRegistered = Expense::factory()->create([
            'title' => 'Gasto registrado actual',
            'amount' => 100000,
            'funded_amount' => 0,
            'status' => ExpenseStatus::Registered,
            'expense_date' => $currentMonthStart,
            'due_date' => $currentMonthStart,
        ]);
        $this->currentPartial = Expense::factory()->create([
            'title' => 'Gasto parcial actual',
            'amount' => 200000,
            'funded_amount' => 100000,
            'status' => ExpenseStatus::Distributed,
            'expense_date' => now()->toDateString(),
            'due_date' => now()->toDateString(),
        ]);
        $this->previousPaid = Expense::factory()->create([
            'title' => 'Gasto pagado anterior',
            'amount' => 300000,
            'funded_amount' => 300000,
            'status' => ExpenseStatus::Paid,
            'expense_date' => $previousMonthStart,
            'due_date' => $previousMonthStart,
        ]);
        $this->futureRegistered = Expense::factory()->create([
            'title' => 'Gasto programado futuro',
            'amount' => 400000,
            'funded_amount' => 0,
            'status' => ExpenseStatus::Registered,
            'expense_date' => $futureMonthStart,
            'due_date' => $futureMonthStart,
        ]);
        $this->currentCancelled = Expense::factory()->create([
            'title' => 'Gasto cancelado',
            'amount' => 500000,
            'status' => ExpenseStatus::Cancelled,
            'expense_date' => now()->toDateString(),
            'due_date' => now()->toDateString(),
        ]);
        $this->currentMonthly = Expense::factory()->create([
            'title' => 'Gasto mensual actual',
            'amount' => 50000,
            'status' => ExpenseStatus::Registered,
            'is_recurring' => true,
            'expense_date' => now()->toDateString(),
            'due_date' => now()->toDateString(),
        ]);
    }

    public function test_overview_widget_shows_period_metrics_without_future_or_cancelled_expenses(): void
    {
        Livewire::test(ExpensesOverviewWidget::class)
            ->assertSee('$350.000')
            ->assertSee('$100.000')
            ->assertSee('$250.000')
            ->assertSee('$150.000')
            ->assertSee('3 gastos registrados')
            ->assertSee('29% del monto del período')
            ->assertSee('3 gastos con saldo')
            ->assertSee('2 gastos sin distribuir')
            ->assertDontSee('$400.000')
            ->assertDontSee('$500.000');
    }

    public function test_overview_widget_previous_period_excludes_current_month_expenses(): void
    {
        Livewire::test(ExpensesOverviewWidget::class)
            ->set('period', 'previous_month')
            ->assertSee('$300.000')
            ->assertSee('$300.000')
            ->assertSee('100% del monto del período')
            ->assertSee('0 gastos con saldo')
            ->assertSee('0 gastos sin distribuir')
            ->assertSee('1 gastos registrados');
    }

    public function test_overview_widget_all_history_includes_past_expenses_only(): void
    {
        Livewire::test(ExpensesOverviewWidget::class)
            ->set('period', 'all')
            ->assertSee('$650.000')
            ->assertSee('$400.000')
            ->assertSee('$250.000')
            ->assertSee('$150.000')
            ->assertSee('4 gastos registrados');
    }

    public function test_list_shows_current_tab_by_default_without_future_expenses(): void
    {
        Livewire::test(ListExpenses::class)
            ->assertCanSeeTableRecords([
                $this->currentRegistered,
                $this->currentPartial,
                $this->previousPaid,
                $this->currentCancelled,
            ])
            ->assertCanNotSeeTableRecords([$this->futureRegistered]);
    }

    public function test_programmed_tab_shows_only_future_registered_expenses(): void
    {
        Livewire::test(ListExpenses::class)
            ->set('activeTab', 'future')
            ->assertCanSeeTableRecords([$this->futureRegistered])
            ->assertCanNotSeeTableRecords([
                $this->currentRegistered,
                $this->currentPartial,
                $this->previousPaid,
                $this->currentCancelled,
            ]);
    }

    public function test_monthly_tab_shows_only_recurring_expenses(): void
    {
        Livewire::test(ListExpenses::class)
            ->set('activeTab', 'monthly')
            ->assertCanSeeTableRecords([$this->currentMonthly])
            ->assertCanNotSeeTableRecords([
                $this->currentRegistered,
                $this->currentPartial,
                $this->futureRegistered,
            ]);
    }

    public function test_all_tab_shows_every_expense(): void
    {
        Livewire::test(ListExpenses::class)
            ->set('activeTab', 'all')
            ->assertCanSeeTableRecords([
                $this->currentRegistered,
                $this->currentPartial,
                $this->previousPaid,
                $this->futureRegistered,
                $this->currentCancelled,
                $this->currentMonthly,
            ]);
    }

    public function test_distribution_and_payment_states_are_independent_columns(): void
    {
        Livewire::test(ListExpenses::class)
            ->assertSee('Por distribuir')
            ->assertSee('Pendiente')
            ->assertSee('Distribuido')
            ->assertSee('Parcial')
            ->assertSee('Saldo $100.000')
            ->assertSee('Cancelado');

        Livewire::test(ListExpenses::class)
            ->set('activeTab', 'future')
            ->assertSee('Programado')
            ->assertSee('No exigible');
    }

    public function test_payment_state_filter_matches_real_funding_data(): void
    {
        Livewire::test(ListExpenses::class)
            ->set('activeTab', 'all')
            ->filterTable('payment_state', 'partial')
            ->assertCanSeeTableRecords([$this->currentPartial])
            ->assertCanNotSeeTableRecords([$this->currentRegistered, $this->previousPaid]);
    }

    public function test_distribution_state_filter_separates_pending_and_scheduled(): void
    {
        Livewire::test(ListExpenses::class)
            ->set('activeTab', 'all')
            ->filterTable('distribution_state', 'pending')
            ->assertCanSeeTableRecords([$this->currentRegistered, $this->currentMonthly])
            ->assertCanNotSeeTableRecords([$this->futureRegistered, $this->currentPartial]);

        Livewire::test(ListExpenses::class)
            ->set('activeTab', 'all')
            ->filterTable('distribution_state', 'scheduled')
            ->assertCanSeeTableRecords([$this->futureRegistered])
            ->assertCanNotSeeTableRecords([$this->currentRegistered, $this->currentPartial]);
    }

    public function test_monthly_header_action_switches_to_monthly_tab(): void
    {
        Livewire::test(ListExpenses::class)
            ->callAction('monthly_expenses')
            ->assertSet('activeTab', 'monthly')
            ->assertCanSeeTableRecords([$this->currentMonthly]);
    }

    public function test_export_action_remains_available_with_new_label(): void
    {
        Livewire::test(ListExpenses::class)
            ->assertActionVisible('export_csv')
            ->callAction('export_csv')
            ->assertFileDownloaded();
    }

    public function test_widget_period_bounds_respect_current_period_labels(): void
    {
        $widget = Livewire::test(ExpensesOverviewWidget::class)->instance();

        Carbon::setTestNow(Carbon::parse('2026-03-31 10:00'));

        try {
            $options = $widget->getPeriodOptions();

            $this->assertSame('marzo 2026', $options['current_month']);
            $this->assertSame('febrero 2026', $options['previous_month']);
            $this->assertSame('Año 2026', $options['current_year']);
            $this->assertSame('2026-03-31', $widget->periodBounds()['to']);
            $this->assertSame('2026-03-01', $widget->periodBounds()['from']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
