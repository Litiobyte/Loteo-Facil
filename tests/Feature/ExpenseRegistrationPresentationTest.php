<?php

namespace Tests\Feature;

use App\Domain\Owners\Services\CommunitySettingsService;
use App\Filament\Admin\Resources\ExpenseResource\Pages\CreateExpense;
use App\Filament\Admin\Resources\ExpenseResource\Pages\EditExpense;
use App\Livewire\DocumentManager;
use App\Models\Expense;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpenseRegistrationPresentationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_create_sheet_retains_fields_and_reactive_distribution_and_recurrence_guidance(): void
    {
        Livewire::test(CreateExpense::class)
            ->assertSeeInOrder(['Información general', 'Configuración del gasto', 'Información adicional', 'Documentos y comprobantes', 'Guía de registro'])
            ->assertFormFieldExists('title')
            ->assertFormFieldExists('expense_category_id')
            ->assertFormFieldExists('supplier_id')
            ->assertFormFieldExists('amount')
            ->assertFormFieldExists('expense_date')
            ->assertFormFieldExists('due_date')
            ->assertFormFieldExists('description')
            ->assertFormFieldExists('notes')
            ->assertFormFieldExists('receipt')
            ->assertFormFieldExists('document_type_id')
            ->assertFormFieldIsHidden('recurrence_end_date')
            ->assertSee('Selecciona un tipo de distribución para continuar.')
            ->assertSee('Desactivado · Gasto puntual.')
            ->set('data.distribution_type', 'proportional_by_hectares')
            ->assertSee('Distribución seleccionada: Proporcional por hectáreas')
            ->set('data.is_recurring', true)
            ->assertFormFieldIsVisible('recurrence_end_date')
            ->assertSee('Activado · Serie mensual de hasta 12 instancias, incluida la primera.')
            ->set('data.is_recurring', false)
            ->assertFormFieldIsHidden('recurrence_end_date')
            ->assertSee('Desactivado · Gasto puntual.');
    }

    public function test_guide_only_lists_distribution_criteria_available_for_the_community(): void
    {
        app(CommunitySettingsService::class)->update([
            'mode' => 'shares',
            'square_meters_per_share' => '800',
            'share_precision' => 4,
            'authorized_shares' => null,
        ], 'Configuración de prueba', $this->admin);

        Livewire::test(CreateExpense::class)
            ->assertSee('Proporcional por acciones')
            ->assertSee('Proporcional por superficie equivalente')
            ->assertDontSee('Proporcional por hectáreas')
            ->assertSee('Personalizada')
            ->assertSee('Permite incluir o excluir socios y definir el reparto por partes iguales, acciones, superficie equivalente, hectáreas o montos manuales.')
            ->assertDontSee('La distribución manual aún no está implementada.')
            ->set('data.distribution_type', 'manual')
            ->assertSee('Distribución seleccionada: Personalizada')
            ->assertSee('Configurar distribución')
            ->assertSee('Distribución personalizada pendiente: configura los socios y el reparto.')
            ->set('data.distribution_type', 'proportional_by_shares')
            ->assertSee('Distribución seleccionada: Proporcional por acciones');
    }

    public function test_edit_keeps_status_fields_and_existing_document_manager_without_new_receipt_upload(): void
    {
        $expense = Expense::factory()->registered()->create(['distribution_type' => 'equal_by_partner']);

        Livewire::test(EditExpense::class, ['record' => $expense->getRouteKey()])
            ->assertSee('Guía de registro')
            ->assertSee('La recurrencia no se cambia al editar.')
            ->assertSee('Adjunta los archivos nuevos con Guardar cambios.')
            ->assertFormFieldIsDisabled('is_recurring')
            ->assertSee('Pagado desde caja')
            ->assertSee('Registrado')
            ->assertSeeLivewire(DocumentManager::class)
            ->fillForm(['title' => 'Gasto actualizado desde hoja compacta'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Gasto actualizado desde hoja compacta', $expense->fresh()->title);
    }

    public function test_owner_still_cannot_access_create_or_edit(): void
    {
        Role::findOrCreate('propietario', 'web');
        $owner = User::factory()->create();
        $owner->assignRole('propietario');
        $this->actingAs($owner);
        $expense = Expense::factory()->registered()->create();

        Livewire::test(CreateExpense::class)->assertForbidden();
        Livewire::test(EditExpense::class, ['record' => $expense->getRouteKey()])->assertForbidden();
    }
}
