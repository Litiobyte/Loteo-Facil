<?php

namespace Tests\Feature;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Domain\Expenses\Enums\ExpenseDistributionType;
use App\Domain\Statements\Services\AdminOwnerStatementService;
use App\Filament\Resources\Propietarios\Pages\CreatePropietario;
use App\Filament\Resources\Propietarios\Pages\EditPropietario;
use App\Filament\Resources\Propietarios\PropietarioResource;
use App\Models\Collection;
use App\Models\CommunitySetting;
use App\Models\Comuna;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\Region;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PropietarioEstadoCuentaTabTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('propietario', 'web');
        $region = Region::query()->create(['nombre' => 'Región de prueba']);
        Comuna::query()->create(['nombre' => 'Comuna de prueba', 'region_id' => $region->id]);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_account_summary_is_above_existing_tabs_and_full_statement_opens(): void
    {
        $owner = Propietario::factory()->create();

        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'amount' => 100000,
            'paid_amount' => 0,
            'status' => ChargeStatus::Pending->value,
            'calculation_type' => ExpenseDistributionType::EqualByPartner->value,
        ]);

        $component = Livewire::test(EditPropietario::class, ['record' => $owner->getRouteKey()])
            ->assertOk()
            ->assertSee('Datos del propietario')
            ->assertSee('Identificación')
            ->assertSee('Contacto y domicilio')
            ->assertSee('Saldo pendiente')
            ->assertSee('Total pagado aplicado')
            ->assertSee('100.000')
            ->assertSee('lf-owner-layout', false)
            ->assertSee('Consultar estado de cuenta completo')
            ->mountAction('statement')
            ->assertActionMounted('statement');

        $this->assertStringContainsString('100.000', $component->instance()->getMountedAction()->getModalContent()->render());
        $this->assertNotContains('App\\Filament\\Resources\\Propietarios\\RelationManagers\\EstadoCuentaRelationManager', PropietarioResource::getRelations());
        $this->assertCount(4, PropietarioResource::getRelations());
    }

    public function test_statement_tab_shows_zero_when_owner_has_no_movements(): void
    {
        $owner = Propietario::factory()->create();

        Livewire::test(EditPropietario::class, ['record' => $owner->getRouteKey()])
            ->assertSee('Total cobrado')
            ->assertSee('Al día')
            ->assertSee('Sin movimientos financieros registrados.');
    }

    public function test_summary_separates_overdue_upcoming_and_undated_remaining_debt(): void
    {
        $owner = Propietario::factory()->create();
        foreach ([
            [100000, 40000, 'partial', today()->subDay()],
            [25000, 0, 'pending', today()],
            [15000, 0, 'pending', today()->addDay()],
            [5000, 0, 'pending', null],
            [20000, 20000, 'paid', today()->subDays(2)],
        ] as [$amount, $paid, $status, $due]) {
            PartnerCharge::factory()->create([
                'propietario_id' => $owner->id, 'amount' => $amount,
                'paid_amount' => $paid, 'status' => $status, 'due_date' => $due,
            ]);
        }

        $account = app(AdminOwnerStatementService::class)->generate($owner);
        $this->assertSame(60000.0, $account['overdue']);
        $this->assertSame(40000.0, $account['upcoming']);
        $this->assertSame(5000.0, $account['undated']);
        $this->assertSame(105000.0, $account['summary']['pending_balance']);
    }

    public function test_capital_contributions_and_unapplied_payments_do_not_reduce_common_expense_debt(): void
    {
        $owner = Propietario::factory()->create();
        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id, 'amount' => 85000, 'due_date' => today()->subDay(),
        ]);
        $before = app(AdminOwnerStatementService::class)->generate($owner);
        $owner->shareContributions()->create([
            'amount' => 900000, 'quantity' => 1, 'reference_date' => today(),
            'community_setting_id' => CommunitySetting::current()->id,
            'created_by' => auth()->id(), 'type' => 'contribution',
            'operation_key' => 'test-capital', 'context' => [],
        ]);
        $after = app(AdminOwnerStatementService::class)->generate($owner);
        $this->assertEquals($before, $after);

        Collection::factory()->pendingApplication()->create([
            'propietario_id' => $owner->id, 'amount' => 50000,
        ]);
        $account = app(AdminOwnerStatementService::class)->generate($owner);
        $this->assertSame(85000.0, $account['summary']['pending_balance']);
        $this->assertSame(0.0, $account['summary']['total_applied']);
        $this->assertSame(50000.0, $account['summary']['credit_balance']);
    }

    public function test_only_latest_three_movements_for_current_owner_are_shown(): void
    {
        $owner = Propietario::factory()->create();
        foreach (range(1, 4) as $day) {
            Collection::factory()->create([
                'propietario_id' => $owner->id, 'collection_date' => today()->subDays($day),
                'amount' => 1000 * $day,
            ]);
        }
        Collection::factory()->cancelled()->create(['propietario_id' => $owner->id, 'collection_date' => today()]);
        Collection::factory()->create(['collection_date' => today()]);

        $account = app(AdminOwnerStatementService::class)->generate($owner);
        $this->assertSame([1000.0, 2000.0, 3000.0], $account['recent']->pluck('amount')->all());
        $this->assertCount(4, $account['movements']);
    }

    public function test_owner_cannot_access_admin_statement(): void
    {
        $owner = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $this->actingAs($owner->user);

        $this->get(PropietarioResource::getUrl('edit', ['record' => $owner]))->assertForbidden();
    }

    public function test_admin_cannot_modify_rut(): void
    {
        $owner = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $originalRut = $owner->rut;

        Livewire::test(EditPropietario::class, ['record' => $owner->getRouteKey()])
            ->assertOk()
            ->assertFormFieldIsDisabled('rut')
            ->fillForm(['rut' => '76.086.428-5'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($originalRut, $owner->fresh()->rut);
    }

    public function test_super_admin_can_modify_rut(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');
        $this->actingAs($superAdmin);

        $owner = Propietario::factory()->create(['rut' => '76086428-5']);
        $owner->user->assignRole('propietario');
        $this->assertNotSame('11.111.111-1', $owner->rut);

        Livewire::test(EditPropietario::class, ['record' => $owner->getRouteKey()])
            ->assertOk()
            ->assertFormFieldIsEnabled('rut')
            ->fillForm(['rut' => '11.111.111-1'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('11111111-1', $owner->fresh()->rut);
    }

    public function test_rut_field_is_enabled_on_create(): void
    {
        Livewire::test(CreatePropietario::class)
            ->assertOk()
            ->assertFormFieldIsEnabled('rut');
    }
}
