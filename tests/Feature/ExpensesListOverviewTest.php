<?php

namespace Tests\Feature;

use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ListExpenses;
use App\Filament\Admin\Widgets\ExpensesOverviewWidget;
use App\Models\Expense;
use App\Models\PartnerCharge;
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

    public function test_overview_widget_defaults_to_all_history_including_future_without_cancelled_expenses(): void
    {
        Livewire::test(ExpensesOverviewWidget::class)
            ->assertSet('period', 'all')
            ->assertSee('$1.050.000')
            ->assertSee('$400.000')
            ->assertSee('$650.000')
            ->assertSee('$550.000')
            ->assertSee('5 gastos registrados')
            ->assertSee('38% del monto del período')
            ->assertSee('4 gastos con saldo')
            ->assertSee('3 gastos sin distribuir')
            ->assertDontSee('$500.000');
    }

    public function test_overview_widget_shows_current_metrics_without_future_or_cancelled_expenses(): void
    {
        Livewire::test(ExpensesOverviewWidget::class)
            ->set('period', 'current_month')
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

    public function test_overview_widget_last_three_months_includes_past_expenses_only(): void
    {
        Livewire::test(ExpensesOverviewWidget::class)
            ->set('period', 'last_3_months')
            ->assertSee('$650.000')
            ->assertSee('$400.000')
            ->assertSee('$250.000')
            ->assertSee('$150.000')
            ->assertSee('4 gastos registrados');
    }

    public function test_overview_widget_next_month_includes_future_expenses(): void
    {
        Livewire::test(ExpensesOverviewWidget::class)
            ->set('period', 'next_month')
            ->assertSee('$400.000')
            ->assertSee('$0')
            ->assertSee('1 gastos registrados')
            ->assertSee('1 gastos con saldo')
            ->assertSee('1 gastos sin distribuir')
            ->assertDontSee('$300.000');
    }

    public function test_overview_widget_custom_range_includes_both_boundary_dates(): void
    {
        Livewire::test(ExpensesOverviewWidget::class)
            ->set('period', 'custom')
            ->assertSee(__('datepickers.select_dates'))
            ->set('customFrom', $this->previousPaid->expense_date->toDateString())
            ->set('customTo', today()->toDateString())
            ->assertSee('$650.000')
            ->assertSee('$400.000')
            ->assertSee('$250.000')
            ->assertSee('$150.000')
            ->assertSee('4 gastos registrados')
            ->assertSee('3 gastos con saldo')
            ->assertSee('2 gastos sin distribuir');
    }

    public function test_overview_widget_incomplete_or_invalid_custom_ranges_show_zero_metrics(): void
    {
        $widget = Livewire::test(ExpensesOverviewWidget::class)->set('period', 'custom');

        foreach ([
            [null, null],
            [today()->toDateString(), null],
            [null, today()->toDateString()],
            ['invalid', today()->toDateString()],
            [today()->toDateString(), now()->subMonthNoOverflow()->toDateString()],
        ] as [$from, $to]) {
            $widget->set('customFrom', $from)->set('customTo', $to)
                ->assertViewHas('stats', function (array $stats): bool {
                    $this->assertSame(['$0', '$0', '$0', '$0'], array_column($stats, 'amount'));

                    return true;
                })
                ->assertSee('0 gastos registrados')
                ->assertSee('0 gastos con saldo')
                ->assertSee('0 gastos sin distribuir');
        }
    }

    public function test_all_table_columns_are_sortable(): void
    {
        $page = Livewire::test(ListExpenses::class)->instance();

        foreach ($page->getTable()->getColumns() as $column) {
            $this->assertTrue($column->isSortable(), $column->getName());
        }
    }

    public function test_distribution_state_sort_matches_displayed_classification_in_both_directions(): void
    {
        $records = [
            $this->currentRegistered,
            $this->currentMonthly,
            $this->futureRegistered,
            $this->currentPartial,
            $this->previousPaid,
            $this->currentCancelled,
        ];

        Livewire::test(ListExpenses::class)
            ->set('activeTab', 'all')
            ->sortTable('distribution_state', 'asc')
            ->assertCanSeeTableRecords($records, inOrder: true)
            ->sortTable('distribution_state', 'desc')
            ->assertCanSeeTableRecords(array_reverse($records), inOrder: true);
    }

    public function test_payment_state_sort_matches_displayed_classification_in_both_directions(): void
    {
        $records = [
            $this->currentCancelled,
            $this->futureRegistered,
            $this->currentRegistered,
            $this->currentMonthly,
            $this->currentPartial,
            $this->previousPaid,
        ];

        Livewire::test(ListExpenses::class)
            ->set('activeTab', 'all')
            ->sortTable('payment_state', 'asc')
            ->assertCanSeeTableRecords($records, inOrder: true)
            ->sortTable('payment_state', 'desc')
            ->assertCanSeeTableRecords(array_reverse($records), inOrder: true);
    }

    public function test_charges_count_column_sorts_using_its_query_alias(): void
    {
        PartnerCharge::factory()->create(['expense_id' => $this->currentPartial->id]);
        PartnerCharge::factory()->count(2)->create(['expense_id' => $this->previousPaid->id]);

        Livewire::test(ListExpenses::class)
            ->set('activeTab', 'all')
            ->sortTable('charges_count', 'asc')
            ->assertCanSeeTableRecords([$this->currentRegistered, $this->currentPartial, $this->previousPaid], inOrder: true)
            ->sortTable('charges_count', 'desc')
            ->assertCanSeeTableRecords([$this->previousPaid, $this->currentPartial, $this->currentRegistered], inOrder: true);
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

    public function test_date_range_filter_includes_boundary_days(): void
    {
        // Los EnhancedDatePickers almacenan estado plano 'Y-m-d'; los límites
        // inclusive se aplican con whereBetween sobre el rango completo.
        $firstDay = Expense::factory()->create([
            'title' => 'Gasto primer día',
            'expense_date' => '2026-01-01',
            'due_date' => '2026-01-01',
            'status' => ExpenseStatus::Registered,
        ]);
        $lastDay = Expense::factory()->create([
            'title' => 'Gasto último día',
            'expense_date' => '2026-01-31',
            'due_date' => '2026-01-31',
            'status' => ExpenseStatus::Registered,
        ]);

        Livewire::test(ListExpenses::class)
            ->filterTable('expense_date_range', [
                'range' => [
                    'from' => '2026-01-01',
                    'to' => '2026-01-31',
                ],
            ])
            ->assertCanSeeTableRecords([$firstDay, $lastDay])
            ->assertCanNotSeeTableRecords([$this->currentRegistered]);

        // Compatibilidad con estado legacy persistido (from/until plano).
        Livewire::test(ListExpenses::class)
            ->filterTable('expense_date_range', [
                'from' => '2026-01-01 00:00:00',
                'until' => '2026-01-31 00:00:00',
            ])
            ->assertCanSeeTableRecords([$firstDay, $lastDay])
            ->assertCanNotSeeTableRecords([$this->currentRegistered]);
    }

    public function test_date_range_filter_ignores_invalid_values(): void
    {
        $januaryExpense = Expense::factory()->create([
            'title' => 'Gasto enero',
            'expense_date' => '2026-01-15',
            'due_date' => '2026-01-15',
            'status' => ExpenseStatus::Registered,
        ]);

        Livewire::test(ListExpenses::class)
            ->filterTable('expense_date_range', [
                'range' => [
                    'from' => 'not-a-date',
                    'to' => '2026-01-31',
                ],
            ])
            ->assertCanSeeTableRecords([$januaryExpense])
            ->assertCanNotSeeTableRecords([$this->currentRegistered]);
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

            $this->assertSame([
                'all' => 'Todo el historial',
                'current_month' => 'Mes en curso',
                'previous_month' => 'Mes anterior',
                'next_month' => 'Próximo mes',
                'last_3_months' => 'Últimos 3 meses',
                'custom' => 'Personalizado',
            ], $options);

            foreach ([
                'all' => ['from' => null, 'to' => null],
                'current_month' => ['from' => '2026-03-01', 'to' => '2026-03-31'],
                'previous_month' => ['from' => '2026-02-01', 'to' => '2026-02-28'],
                'next_month' => ['from' => '2026-04-01', 'to' => '2026-04-30'],
                'last_3_months' => ['from' => '2026-01-01', 'to' => '2026-03-31'],
            ] as $period => $bounds) {
                $widget->period = $period;
                $this->assertSame($bounds, $widget->periodBounds());
            }
        } finally {
            Carbon::setTestNow();
        }
    }
}
