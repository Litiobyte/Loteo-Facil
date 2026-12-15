<?php

namespace Tests\Feature\Admin;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Admin\Resources\ShareHoldingResource\Pages\ManageShareHoldings;
use App\Filament\Admin\Widgets\AssignedAreaStatWidget;
use App\Filament\Admin\Widgets\CollectionsTrendChartWidget;
use App\Filament\Admin\Widgets\CommunityStatusWidget;
use App\Filament\Admin\Widgets\DashboardAlertsWidget;
use App\Filament\Admin\Widgets\DashboardMetricsWidget;
use App\Filament\Admin\Widgets\ExpensesByCategoryWidget;
use App\Filament\Admin\Widgets\LatestCollectionsTableWidget;
use App\Filament\Admin\Widgets\ShareContributionsStatWidget;
use App\Filament\Admin\Widgets\TopDelinquentOwnersWidget;
use App\Filament\Admin\Widgets\TotalOwnersStatWidget;
use App\Models\CommunitySetting;
use App\Models\Etapa;
use App\Models\Lote;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\ShareHolding;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminDashboardLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_share_contribution_summary_is_not_on_dashboard_but_remains_available_to_resource_pages(): void
    {
        $this->assertContains(ShareContributionsStatWidget::class, Filament::getPanel('admin')->getWidgets());
        $this->assertNotContains(ShareContributionsStatWidget::class, (new Dashboard)->getWidgets());
        $this->assertContains(CommunityStatusWidget::class, (new Dashboard)->getWidgets());
        $this->assertNotContains(TotalOwnersStatWidget::class, (new Dashboard)->getWidgets());
        $this->assertNotContains(TotalOwnersStatWidget::class, Filament::getPanel('admin')->getWidgets());
        $this->assertContains(
            ShareContributionsStatWidget::class,
            (new \ReflectionMethod(ManageShareHoldings::class, 'getHeaderWidgets'))
                ->invoke(new ManageShareHoldings),
        );
    }

    public function test_admin_dashboard_orders_two_rows_of_financial_and_owner_cards(): void
    {
        $widgets = array_values(array_filter(
            (new Dashboard)->getWidgets(),
            fn (string $widget): bool => in_array($widget, [
                DashboardMetricsWidget::class,
                DashboardAlertsWidget::class,
                CommunityStatusWidget::class,
                CollectionsTrendChartWidget::class,
                TopDelinquentOwnersWidget::class,
                ExpensesByCategoryWidget::class,
                LatestCollectionsTableWidget::class,
            ], true),
        ));

        $this->assertSame([
            DashboardMetricsWidget::class,
            DashboardAlertsWidget::class,
            CommunityStatusWidget::class,
            CollectionsTrendChartWidget::class,
            TopDelinquentOwnersWidget::class,
            ExpensesByCategoryWidget::class,
            LatestCollectionsTableWidget::class,
        ], $widgets);
        $this->assertSame($widgets, (new Dashboard)->getWidgets());

        $columns = (new Dashboard)->getColumns();
        $this->assertSame(12, $columns['md']);
        $this->assertSame(20, $columns['2xl']);

        foreach (['md' => ['full', 'full', 'full', 7, 5, 7, 5], '2xl' => ['full', 'full', 'full', 12, 8, 12, 8]] as $breakpoint => $spans) {
            $this->assertSame($spans, array_map(function (string $widget) use ($breakpoint): int|string {
                $span = (new $widget)->getColumnSpan();

                return is_array($span) ? $span[$breakpoint] : $span;
            }, $widgets));
        }
    }

    public function test_dashboard_owner_count_and_area_use_active_shares(): void
    {
        CommunitySetting::current()->update(['mode' => 'shares']);
        $active = Propietario::factory()->create();
        $inactive = Propietario::factory()->create();
        ShareHolding::query()->create([
            'propietario_id' => $active->id, 'quantity' => '2',
            'square_meters_per_share' => '800', 'acquired_at' => today(), 'status' => 'active',
        ]);
        ShareHolding::query()->create([
            'propietario_id' => $inactive->id, 'quantity' => '3',
            'square_meters_per_share' => '800', 'acquired_at' => today(), 'status' => 'inactive',
        ]);
        PartnerCharge::factory()->create(['propietario_id' => $active->id, 'status' => ChargeStatus::Pending->value]);

        $this->assertSame('1', $this->statValue(TotalOwnersStatWidget::class));
        $this->assertSame('0,16 ha', $this->statValue(AssignedAreaStatWidget::class));
    }

    public function test_dashboard_assigned_area_in_mixed_mode_adds_sold_active_lots_once(): void
    {
        CommunitySetting::current()->update(['mode' => 'mixed']);
        $owner = Propietario::factory()->create();
        ShareHolding::query()->create([
            'propietario_id' => $owner->id, 'quantity' => '1',
            'square_meters_per_share' => '800', 'acquired_at' => today(), 'status' => 'active',
        ]);
        $lot = Lote::factory()->create([
            'etapa_id' => Etapa::factory()->create()->id,
            'estado' => 'vendido',
            'metros_cuadrados' => 1200,
        ]);
        $owner->lotes()->attach($lot->id, ['status' => 'active', 'assigned_at' => now()]);

        $this->assertSame('1', $this->statValue(TotalOwnersStatWidget::class));
        $this->assertSame('0,2 ha', $this->statValue(AssignedAreaStatWidget::class));
    }

    public function test_secondary_dashboard_cards_are_hidden_for_owner_role(): void
    {
        Role::findOrCreate('propietario', 'web');
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $this->actingAs($user);

        $this->assertFalse(TotalOwnersStatWidget::canView());
        $this->assertFalse(AssignedAreaStatWidget::canView());
    }

    public function test_secondary_cards_render_with_compact_class_and_labels(): void
    {
        Role::findOrCreate('admin', 'web');
        $user = User::factory()->create();
        $user->assignRole('admin');
        $this->actingAs($user);

        Livewire::test(TotalOwnersStatWidget::class)
            ->assertOk()
            ->assertSee('Total de socios')
            ->assertSee('lf-secondary-stat');

        Livewire::test(AssignedAreaStatWidget::class)
            ->assertOk()
            ->assertSee('Superficie equivalente (asignada)')
            ->assertSee('lf-secondary-stat');
    }

    private function statValue(string $widget): string
    {
        return (string) (new \ReflectionMethod($widget, 'getStats'))->invoke(new $widget)[0]->getValue();
    }
}
