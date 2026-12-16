<?php

namespace Tests\Feature;

use App\Domain\Owners\Services\CommunitySettingsService;
use App\Domain\Owners\Services\ShareHoldingService;
use App\Filament\Admin\Resources\AccountingPeriods\Pages\ListAccountingPeriods;
use App\Filament\Admin\Resources\CollectionResource;
use App\Filament\Admin\Resources\CollectionResource\Pages\ListCollections;
use App\Filament\Admin\Resources\CommunicationResource\Pages\ManageCommunications;
use App\Filament\Admin\Resources\CommunitySettingResource;
use App\Filament\Admin\Resources\CommunitySettingResource\Pages\ManageCommunitySettings;
use App\Filament\Admin\Resources\DocumentCategories\DocumentCategoryResource;
use App\Filament\Admin\Resources\DocumentTypes\DocumentTypeResource;
use App\Filament\Admin\Resources\ExpenseCategoryResource;
use App\Filament\Admin\Resources\ExpenseCategoryResource\Pages\ManageExpenseCategories;
use App\Filament\Admin\Resources\ExpenseFundingPayments\Pages\ListExpenseFundingPayments;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ListExpenses;
use App\Filament\Admin\Resources\PartnerChargeResource\Pages\ListPartnerCharges;
use App\Filament\Admin\Resources\ShareHoldingResource;
use App\Filament\Admin\Resources\ShareHoldingResource\Pages\ManageShareHoldings;
use App\Filament\Owner\Resources\Cobros\Pages\ListMisCobros;
use App\Filament\Resources\Users\UserResource;
use App\Models\Collection;
use App\Models\ExpenseFundingPayment;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FilamentAdminTableDefaultsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_admin_panel_uses_full_content_width(): void
    {
        $this->assertSame(Width::Full, Filament::getPanel('admin')->getMaxContentWidth());
    }

    public function test_admin_panel_disables_global_search(): void
    {
        $this->assertNull(Filament::getPanel('admin')->getGlobalSearchProvider());
    }

    public function test_imports_navigation_is_last_and_settings_remain_in_order(): void
    {
        $groups = collect(Filament::getPanel('admin')->getNavigation())->values();

        $this->assertSame([
            'Finanzas',
            'Loteo',
            'Comunicaciones',
            'Archivos',
            'Configuración',
            'Importaciones',
        ], $groups->map(fn ($group): ?string => $group->getLabel())->filter()->values()->all());

        $this->assertTrue($groups->last()->isCollapsed());
        $configurationGroup = $groups->first(fn ($group): bool => $group->getLabel() === 'Configuración');
        $this->assertTrue($configurationGroup->isCollapsed());

        $items = collect($configurationGroup->getItems())->values();

        $this->assertSame([
            'Categorías de archivos',
            DocumentTypeResource::getNavigationLabel(),
            ExpenseCategoryResource::getNavigationLabel(),
            'Configuración de comunidad',
        ], $items->map(fn ($item): string => $item->getLabel())->all());
        $this->assertSame([
            DocumentCategoryResource::getUrl(),
            DocumentTypeResource::getUrl(),
            ExpenseCategoryResource::getUrl(),
            CommunitySettingResource::getUrl(),
        ], $items->map(fn ($item): string => $item->getUrl())->all());

        $this->get(CommunitySettingResource::getUrl())->assertOk();
    }

    public function test_admin_tables_offer_search_column_selection_and_sorting(): void
    {
        foreach ([
            ManageShareHoldings::class,
            ManageCommunications::class,
            ManageCommunitySettings::class,
            ListPartnerCharges::class,
            ListCollections::class,
            ManageExpenseCategories::class,
            ListExpenses::class,
            ListExpenseFundingPayments::class,
            ListAccountingPeriods::class,
        ] as $page) {
            $table = Livewire::test($page)->assertOk()->instance()->getTable();

            $this->assertTrue($table->isSearchable(), $page);
            $this->assertTrue($table->hasColumnManager(), $page);
            $this->assertNotEmpty(array_filter($table->getColumns(), fn ($column): bool => $column->isSortable()), $page);

            foreach ($table->getColumns() as $column) {
                $this->assertSame('fit-content', $column->getWidth(), $page);
                $this->assertSame('width: fit-content; max-width: 15.625rem; overflow-wrap: anywhere;', $column->getExtraCellAttributes()['style'], $page);

                if ($column instanceof TextColumn) {
                    $this->assertTrue($column->canWrap(), $page);
                    $this->assertNull($column->getCharacterLimit(), $page);
                }
            }
        }
    }

    public function test_admin_tables_show_the_filters_form_in_two_columns(): void
    {
        foreach ([
            ManageShareHoldings::class,
            ListPartnerCharges::class,
            ListCollections::class,
            ListExpenses::class,
        ] as $page) {
            $table = Livewire::test($page)->assertOk()->instance()->getTable();

            $this->assertSame(2, $table->getFiltersFormColumns(), $page);
        }
    }

    public function test_owner_panel_tables_keep_the_default_single_column_filters_form(): void
    {
        Role::findOrCreate('propietario', 'web');
        $propietario = Propietario::factory()->create();
        $propietario->user->assignRole('propietario');
        $this->actingAs($propietario->user);
        Filament::setCurrentPanel(Filament::getPanel('owner'));

        $table = Livewire::test(ListMisCobros::class)->assertOk()->instance()->getTable();

        $this->assertSame(1, $table->getFiltersFormColumns());
    }

    public function test_expense_outflow_and_closing_tables_allow_showing_and_hiding_every_column(): void
    {
        foreach ([ListExpenses::class, ListExpenseFundingPayments::class, ListAccountingPeriods::class] as $page) {
            $component = Livewire::test($page)->assertOk();
            $table = $component->instance()->getTable();
            $defaultState = $component->get('tableColumns');

            foreach ($table->getColumns() as $column) {
                $this->assertTrue($column->isToggleable(), "{$page}: {$column->getName()}");
            }

            foreach ([false, true] as $visible) {
                $state = array_map(fn (array $column): array => array_replace($column, ['isToggled' => $visible]), $defaultState);
                $component->call('applyTableColumnManager', $state)->assertOk();

                $visibleColumns = $component->instance()->getTable()->getVisibleColumns();
                $this->assertCount($visible ? count($defaultState) : 0, $visibleColumns, $page);

                $restored = Livewire::test($page)->assertOk();
                $this->assertCount($visible ? count($defaultState) : 0, $restored->instance()->getTable()->getVisibleColumns(), $page);
            }

            $component->call('resetTableColumnManager')->assertOk();
            $this->assertSame($defaultState, $component->get('tableColumns'), $page);
        }
    }

    public function test_participations_is_a_single_root_item_immediately_after_users(): void
    {
        app(CommunitySettingsService::class)->update([
            'mode' => 'shares', 'square_meters_per_share' => '800', 'share_precision' => 4, 'authorized_shares' => null,
        ], 'Prueba navegación', auth()->user());

        $groups = collect(Filament::getPanel('admin')->getNavigation());
        $this->assertSame(['Finanzas', 'Loteo', 'Comunicaciones', 'Archivos', 'Administración', 'Configuración', 'Importaciones'],
            collect(Filament::getPanel('admin')->getNavigationGroups())->map(fn ($group): ?string => $group->getLabel())->values()->all());
        $this->assertSame(['Finanzas', 'Comunicaciones', 'Archivos', 'Configuración', 'Importaciones'],
            $groups->map(fn ($group): ?string => $group->getLabel())->filter()->values()->all());
        $rootItems = collect($groups->first(fn ($group): bool => $group->getLabel() === null)->getItems())->values();
        $usersIndex = $rootItems->search(fn ($item): bool => $item->getUrl() === UserResource::getUrl());

        $this->assertNotFalse($usersIndex);
        $this->assertNull(ShareHoldingResource::getNavigationGroup());
        $this->assertSame(ShareHoldingResource::getUrl(), $rootItems[$usersIndex + 1]->getUrl());
        $this->assertCount(1, $groups->flatMap(fn ($group) => $group->getItems())
            ->filter(fn ($item): bool => $item->getLabel() === 'Participaciones'));
    }

    public function test_collection_bulk_delete_preserves_payments_with_allocations(): void
    {
        $charge = PartnerCharge::factory()->create(['amount' => 100, 'paid_amount' => 0, 'remaining_amount' => 100]);
        $allocated = Collection::factory()->create(['propietario_id' => $charge->propietario_id, 'amount' => 100]);
        CollectionResource::applyAutomatically($allocated);
        $deletable = Collection::factory()->create();

        Livewire::test(ListCollections::class)
            ->callTableBulkAction('delete', [$allocated, $deletable]);

        $this->assertModelExists($allocated);
        $this->assertModelMissing($deletable);
        $this->assertSame(1, $allocated->allocations()->count());
    }

    public function test_collection_table_columns_are_all_toggleable(): void
    {
        $page = Livewire::test(ListCollections::class);
        $columns = CollectionResource::table(Table::make($page->instance()))->getColumns();

        $this->assertNotEmpty($columns);
        foreach ($columns as $column) {
            $this->assertTrue($column->isToggleable(), "La columna {$column->getName()} debe ser toggleable.");
        }
        $visible = collect($columns)->filter(fn ($column): bool => $column->isToggleable() && ! $column->isToggledHiddenByDefault())->keys()->all();
        $this->assertSame(
            ['propietario.nombre', 'amount', 'collection_date', 'collection_method', 'status', 'confirmation_status', 'applied_amount', 'unapplied_amount'],
            $visible,
        );
    }

    public function test_share_table_searches_and_sorts_real_owner_name_columns(): void
    {
        app(CommunitySettingsService::class)->update([
            'mode' => 'shares', 'square_meters_per_share' => '800', 'share_precision' => 4, 'authorized_shares' => null,
        ], 'Prueba de tabla', auth()->user());
        $owner = Propietario::factory()->create(['nombre' => 'Ana', 'apellido' => 'Zeta']);
        $other = Propietario::factory()->create(['nombre' => 'Beto', 'apellido' => 'Alfa']);
        $service = app(ShareHoldingService::class);
        $first = $service->acquire($owner, '10', today()->toDateString(), 'table-first', 'Prueba', auth()->user());
        $second = $service->acquire($other, '20', today()->toDateString(), 'table-second', 'Prueba', auth()->user());

        Livewire::test(ManageShareHoldings::class)
            ->sortTable('nombre_completo')
            ->assertCanSeeTableRecords([$owner, $other], inOrder: true)
            ->sortTable('nombre_completo', 'desc')
            ->assertCanSeeTableRecords([$other, $owner], inOrder: true)
            ->searchTable('Zeta')
            ->assertCanSeeTableRecords([$owner])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_protected_tables_do_not_offer_bulk_deletion(): void
    {
        foreach ([ManageShareHoldings::class, ManageCommunitySettings::class, ListPartnerCharges::class, ListExpenseFundingPayments::class] as $page) {
            $table = Livewire::test($page)->instance()->getTable();

            $this->assertNull($table->getBulkAction('delete'), "{$page} no debe ofrecer eliminación masiva.");
        }
    }

    public function test_super_admin_egress_deletion_is_individual_not_bulk(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $this->actingAs(User::factory()->create()->assignRole('super_admin'));
        $payment = ExpenseFundingPayment::factory()->voided()->create();

        $page = Livewire::test(ListExpenseFundingPayments::class)
            ->assertTableActionVisible('delete', $payment);

        $this->assertNull($page->instance()->getTable()->getBulkAction('delete'));
    }
}
