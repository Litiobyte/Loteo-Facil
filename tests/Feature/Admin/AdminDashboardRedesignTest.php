<?php

namespace Tests\Feature\Admin;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Filament\Admin\Resources\CollectionResource;
use App\Filament\Admin\Widgets\CollectionsTrendChartWidget;
use App\Filament\Admin\Widgets\CommunityStatusWidget;
use App\Filament\Admin\Widgets\DashboardAlertsWidget;
use App\Filament\Admin\Widgets\DashboardMetricsWidget;
use App\Filament\Admin\Widgets\ExpensesByCategoryWidget;
use App\Filament\Admin\Widgets\LatestCollectionsTableWidget;
use App\Filament\Admin\Widgets\TopDelinquentOwnersWidget;
use App\Models\Collection;
use App\Models\CommunitySetting;
use App\Models\Etapa;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseFundingPayment;
use App\Models\Lote;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\ShareHolding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminDashboardRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 15)->startOfDay());
        foreach (['admin', 'super_admin', 'propietario'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
    }

    public function test_metrics_reuse_cash_and_portfolio_totals_and_display_coverage(): void
    {
        $expense = Expense::factory()->distributed()->create([
            'amount' => 100000, 'funded_amount' => 20000,
            'expense_date' => today()->subDays(10), 'due_date' => today(),
        ]);
        Expense::factory()->registered()->create(['amount' => 900000, 'due_date' => today()->subDay()]);
        Expense::factory()->distributed()->create(['amount' => 700000, 'due_date' => today()->addDay()]);
        PartnerCharge::factory()->create([
            'expense_id' => $expense->id, 'amount' => 30000, 'paid_amount' => 10000,
            'status' => ChargeStatus::Partial,
        ]);
        Collection::factory()->create(['amount' => 60000, 'unapplied_amount' => 60000]);
        Collection::factory()->pendingConfirmation()->create(['amount' => 99000, 'unapplied_amount' => 99000]);
        ExpenseFundingPayment::factory()->create(['expense_id' => $expense->id, 'amount' => 20000]);
        ExpenseFundingPayment::factory()->voided()->create(['expense_id' => $expense->id, 'amount' => 5000]);

        Livewire::test(DashboardMetricsWidget::class)
            ->assertSee('Saldo disponible en caja')
            ->assertSee('$40.000')
            ->assertSee('Cobros pendientes de recaudar')
            ->assertSee('$20.000')
            ->assertSee('Gastos vencidos por pagar')
            ->assertSee('$80.000')
            ->assertSee('Cobertura de obligaciones vencidas')
            ->assertSee('50,00 %');
    }

    public function test_coverage_handles_no_overdue_obligations_and_negative_cash(): void
    {
        Livewire::test(DashboardMetricsWidget::class)->assertSee('0,00 %');
        ExpenseFundingPayment::factory()->create(['amount' => 10000]);
        Livewire::test(DashboardMetricsWidget::class)
            ->assertSee('$-10.000')
            ->assertSee('lf-dash-danger');
    }

    public function test_alerts_include_only_pending_non_cancelled_collections(): void
    {
        Collection::factory()->pendingConfirmation()->count(2)->create(['amount' => 25000, 'unapplied_amount' => 25000]);
        Collection::factory()->pendingConfirmation()->cancelled()->create(['amount' => 90000, 'unapplied_amount' => 90000]);
        Livewire::test(DashboardAlertsWidget::class)
            ->assertSee('2 recaudaciones pendientes de confirmación ($50.000)')
            ->assertSee('Revisar')
            ->assertSee('+ Recaudación')
            ->assertSee('+ Gasto')
            ->assertSee('Consultar cobros')
            ->assertSee('+ Egreso')
            ->assertDontSee('Dinero sin aplicar:');
    }

    public function test_empty_alerts_are_compact_and_other_alerts_use_existing_totals(): void
    {
        Livewire::test(DashboardAlertsWidget::class)->assertSee('Sin alertas pendientes');
        Expense::factory()->distributed()->create(['amount' => 80000, 'funded_amount' => 30000, 'due_date' => today()]);
        Collection::factory()->create(['amount' => 25000, 'unapplied_amount' => 25000]);
        Livewire::test(DashboardAlertsWidget::class)
            ->assertSee('Gastos vencidos por pagar: $50.000')
            ->assertSee('Dinero sin aplicar: $25.000')
            ->assertDontSee('Sin alertas pendientes');
    }

    public function test_community_distinguishes_overdue_and_upcoming_active_owners(): void
    {
        $overdue = Propietario::factory()->create();
        $upcoming = Propietario::factory()->create();
        $onTime = Propietario::factory()->create();
        $inactive = Propietario::factory()->create();
        foreach ([$overdue, $upcoming, $onTime] as $owner) {
            $this->attachActiveSoldLot($owner);
        }
        $this->attachInactiveSoldLot($inactive);
        PartnerCharge::factory()->create(['propietario_id' => $overdue->id, 'due_date' => today()->subDay()]);
        PartnerCharge::factory()->create(['propietario_id' => $upcoming->id, 'due_date' => today()]);
        PartnerCharge::factory()->create(['propietario_id' => $inactive->id, 'due_date' => today()->subDay()]);

        $widget = Livewire::test(CommunityStatusWidget::class)
            ->assertSee('Socios activos')
            ->assertSee('Socios al día')
            ->assertSee('Con saldo pendiente')
            ->assertSee('1 morosos · 1 con cobros por vencer')
            ->assertSee('33,3 %');
        $metrics = $this->viewData($widget->instance());
        $this->assertSame(3, $metrics['active_owners_count']);
        $this->assertSame(1, $metrics['owners_on_time_count']);
        $this->assertSame(2, $metrics['delinquent_owners_count']);
    }

    public function test_community_detailed_counts_are_distinct_and_respect_share_mode(): void
    {
        CommunitySetting::current()->update(['mode' => 'shares']);
        $owner = Propietario::factory()->create();
        ShareHolding::query()->create([
            'propietario_id' => $owner->id, 'quantity' => '2', 'square_meters_per_share' => '800',
            'acquired_at' => today(), 'status' => 'active',
        ]);
        PartnerCharge::factory()->count(2)->create(['propietario_id' => $owner->id, 'due_date' => today()->subDay()]);
        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'due_date' => today()->addDay()]);
        $data = $this->viewData(new CommunityStatusWidget);
        $this->assertSame(1, $data['morosos']);
        $this->assertSame(1, $data['pendientes_no_vencidos']);
        $this->assertSame(1, $data['delinquent_owners_count']);
        $this->assertGreaterThanOrEqual($data['morosos'], $data['delinquent_owners_count']);
        $this->assertGreaterThanOrEqual($data['pendientes_no_vencidos'], $data['delinquent_owners_count']);
        $this->assertSame(1, $data['active_owners_count']);
        $this->assertSame('0,16 ha', $data['area']);
        Livewire::test(CommunityStatusWidget::class)
            ->assertSee('<small>Con saldo pendiente</small><strong class="lf-dash-value lf-dash-warning">1</strong>', false)
            ->assertSee('1 morosos · 1 con cobros por vencer');
    }

    public function test_all_dashboard_widgets_have_explicit_admin_role_visibility(): void
    {
        $widgets = [
            DashboardMetricsWidget::class, DashboardAlertsWidget::class, CommunityStatusWidget::class,
            ExpensesByCategoryWidget::class, CollectionsTrendChartWidget::class,
            TopDelinquentOwnersWidget::class, LatestCollectionsTableWidget::class,
        ];
        foreach ($widgets as $widget) {
            $this->assertTrue($widget::canView());
        }
        $owner = User::factory()->create();
        $owner->assignRole('propietario');
        $this->actingAs($owner);
        foreach ($widgets as $widget) {
            $this->assertFalse($widget::canView());
        }
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');
        $this->actingAs($superAdmin);
        foreach ($widgets as $widget) {
            $this->assertTrue($widget::canView());
        }
    }

    public function test_category_donut_displays_real_categories_percentages_and_amounts(): void
    {
        $legal = ExpenseCategory::factory()->create(['name' => 'Gastos legales']);
        $roads = ExpenseCategory::factory()->create(['name' => 'Caminos']);
        Expense::factory()->create(['expense_category_id' => $legal->id, 'amount' => 75000, 'expense_date' => today(), 'due_date' => today()]);
        Expense::factory()->create(['expense_category_id' => $roads->id, 'amount' => 25000, 'expense_date' => today(), 'due_date' => today()]);
        Expense::factory()->cancelled()->create(['expense_category_id' => $roads->id, 'amount' => 90000, 'expense_date' => today(), 'due_date' => today()]);
        Livewire::test(ExpensesByCategoryWidget::class)
            ->assertSee('Gastos legales')
            ->assertSee('Caminos')
            ->assertSee('$100.000')
            ->assertSee('$75.000')
            ->assertSee('75,0%')
            ->assertSee('25,0%')
            ->assertSee('stroke-dasharray="75 25"', false);
    }

    public function test_categories_empty_state_and_period_event_listener(): void
    {
        $this->assertFalse(ExpensesByCategoryWidget::isLazyLoaded());
        $widget = Livewire::test(ExpensesByCategoryWidget::class)
            ->assertSee('No hay gastos registrados en el período seleccionado.');
        Expense::factory()->create(['amount' => 12345, 'expense_date' => now()->subMonths(8)]);
        $widget->call('syncPeriod', '12')->assertSet('period', '12')->assertSee('$12.345');
        $widget->dispatch('dashboard-period-changed', period: '3')
            ->assertSet('period', '3')
            ->assertSee('No hay gastos registrados en el período seleccionado.');
        $widget->call('syncPeriod', '9')->assertSet('period', '6');
    }

    public function test_category_poll_refreshes_totals_and_percentages_without_resetting_period(): void
    {
        $legal = ExpenseCategory::factory()->create(['name' => 'Legales']);
        $roads = ExpenseCategory::factory()->create(['name' => 'Caminos']);
        Expense::factory()->create([
            'expense_category_id' => $legal->id, 'amount' => 75000,
            'expense_date' => today()->subMonths(8), 'due_date' => today(),
        ]);
        $widget = Livewire::test(ExpensesByCategoryWidget::class)
            ->call('syncPeriod', '12')
            ->assertSee('$75.000')
            ->assertSee('100,0%')
            ->assertSee('wire:poll.60s="refreshData"', false);

        Expense::factory()->create([
            'expense_category_id' => $roads->id, 'amount' => 25000,
            'expense_date' => today()->subMonths(7), 'due_date' => today(),
        ]);
        $widget->call('refreshData')
            ->assertSet('period', '12')
            ->assertSee('$100.000')
            ->assertSee('75,0%')
            ->assertSee('25,0%');
    }

    public function test_categories_group_beyond_palette_into_other(): void
    {
        foreach (range(1, 9) as $index) {
            Expense::factory()->create([
                'expense_category_id' => ExpenseCategory::factory()->create(['name' => "Categoría {$index}"])->id,
                'amount' => $index * 1000, 'expense_date' => today(), 'due_date' => today(),
            ]);
        }
        $data = $this->viewData(new ExpensesByCategoryWidget);
        $this->assertCount(8, $data['rows']);
        $this->assertSame('Otras', $data['rows'][7]['name']);
        $this->assertSame(3000.0, $data['rows'][7]['total']);
        $this->assertEqualsWithDelta(100, array_sum(array_column($data['rows'], 'percent')), 0.00001);
    }

    public function test_chart_dispatches_period_and_uses_dataset_types_and_raw_clp_callbacks(): void
    {
        $chart = Livewire::test(CollectionsTrendChartWidget::class)
            ->set('period', '24')->call('selectPeriod')
            ->assertDispatched('dashboard-period-changed', period: '24')
            ->assertSee("toLocaleString('es-CL')", false);
        $data = $this->viewData($chart->instance(), 'getData');
        $this->assertSame('bar', $data['datasets'][0]['type']);
        $this->assertSame('bar', $data['datasets'][1]['type']);
        $chart->call('selectTab', 'expenses');
        $this->assertSame('line', $this->viewData($chart->instance(), 'getData')['datasets'][0]['type']);
    }

    public function test_cumulative_chart_includes_history_before_selected_period(): void
    {
        Expense::factory()->create(['amount' => 50000, 'expense_date' => today()->subMonths(10)]);
        Expense::factory()->cancelled()->create(['amount' => 99000, 'expense_date' => today()->subMonths(10)]);
        Expense::factory()->create(['amount' => 20000, 'expense_date' => today(), 'due_date' => today()]);
        $chart = Livewire::test(CollectionsTrendChartWidget::class)->call('selectTab', 'cumulative');
        $data = $this->viewData($chart->instance(), 'getData');
        $this->assertSame(50000.0, $data['datasets'][0]['data'][0]);
        $this->assertSame(70000.0, $data['datasets'][0]['data'][5]);
        $this->assertTrue($data['datasets'][0]['fill']);
    }

    public function test_top_overdue_limits_to_five_and_latest_collection_links_to_view(): void
    {
        foreach (range(1, 6) as $index) {
            PartnerCharge::factory()->create(['amount' => $index * 10000, 'due_date' => today()->subDay()]);
        }
        $rows = $this->viewData(new TopDelinquentOwnersWidget)['rows'];
        $this->assertCount(5, $rows);
        $this->assertSame(60000.0, $rows[0]['overdue_total']);
        $collection = Collection::factory()->create();
        Livewire::test(LatestCollectionsTableWidget::class)
            ->assertSee(CollectionResource::getUrl('view', ['record' => $collection->id], true, 'admin'), false);
    }

    private function viewData(object $widget, string $method = 'getViewData'): array
    {
        return (new \ReflectionMethod($widget, $method))->invoke($widget);
    }

    private function attachActiveSoldLot(Propietario $owner): void
    {
        $etapa = Etapa::factory()->create();
        $lot = Lote::factory()->create([
            'etapa_id' => $etapa->id,
            'estado' => 'vendido',
        ]);

        $owner->lotes()->attach($lot->id, [
            'status' => 'active',
            'assigned_at' => now(),
        ]);
    }

    private function attachInactiveSoldLot(Propietario $owner): void
    {
        $etapa = Etapa::factory()->create();
        $lot = Lote::factory()->create([
            'etapa_id' => $etapa->id,
            'estado' => 'vendido',
        ]);

        $owner->lotes()->attach($lot->id, [
            'status' => 'inactive',
            'assigned_at' => now()->subDays(10),
            'unassigned_at' => now()->subDay(),
        ]);
    }
}
