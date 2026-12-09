<?php

namespace Tests\Feature;

use App\Domain\Expenses\Enums\ExpenseDistributionType;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Filament\Admin\Resources\ExpenseResource;
use App\Filament\Admin\Resources\ExpenseResource\Pages\EditExpense;
use App\Models\Expense;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use Filament\Actions\Exceptions\ActionNotResolvableException;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpenseEditOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function deleteAction(): TestAction
    {
        return TestAction::make('delete')->schemaComponent('form-actions', 'content');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('propietario', 'web');
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_financial_status_is_display_only_and_cannot_be_forged_in_the_save_payload(): void
    {
        $expense = Expense::factory()->registered()->create(['distribution_type' => 'equal_by_partner']);
        $component = Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->assertSee('Registrado')->assertSee('Pagado desde caja')
            ->set('data.status', 'distributed')
            ->set('data.funded_amount', 999)
            ->fillForm(['title' => 'Título corregido']);
        $state = $component->instance()->form->getState();
        $this->assertArrayNotHasKey('status', $state);
        $this->assertArrayNotHasKey('funded_amount', $state);
        $this->assertStringNotContainsString('id="form.status"', $component->html());
        $this->assertStringNotContainsString('id="form.funded_amount"', $component->html());
        $component->call('save')->assertHasNoFormErrors();
        $this->assertSame(ExpenseStatus::Registered, $expense->fresh()->status);
        $this->assertSame('0.00', $expense->fresh()->funded_amount);
        $this->assertSame('Título corregido', $expense->fresh()->title);
    }

    public function test_manual_distribution_edit_rejects_a_sum_that_does_not_match_the_expense(): void
    {
        $owners = Propietario::factory()->count(2)->create();
        $expense = Expense::factory()->registered()->create([
            'amount' => '1000.00',
            'distribution_type' => ExpenseDistributionType::Manual,
            'manual_distribution' => [
                ['propietario_id' => $owners[0]->id, 'amount' => '600.00'],
                ['propietario_id' => $owners[1]->id, 'amount' => '400.00'],
            ],
        ]);

        Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->fillForm([
                'manual_distribution' => [
                    ['propietario_id' => $owners[0]->id, 'amount' => 600],
                    ['propietario_id' => $owners[1]->id, 'amount' => 300],
                ],
            ])
            ->call('save')
            ->assertHasFormErrors(['manual_distribution']);

        $this->assertSame('400.00', $expense->fresh()->manual_distribution[1]['amount']);
    }

    public function test_registered_expense_can_be_deleted_with_confirmation(): void
    {
        $expense = Expense::factory()->registered()->create();
        $component = Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->assertActionVisible($this->deleteAction())->mountAction($this->deleteAction());
        $headerNames = array_map(fn ($action): string => $action->getName(), $component->instance()->getCachedHeaderActions());
        $this->assertNotContains('delete', $headerNames);
        $this->assertContains('reverse_distribution', $headerNames);
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$component->html());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//form//*[@id="content.form-actions"]//*[contains(concat(" ", normalize-space(@class), " "), " expense-delete-action ")]')->length);
        $this->assertStringContainsString('.expense-delete-action { margin-inline-start: auto; }', $component->html());
        $this->assertTrue($component->instance()->getMountedAction()->isConfirmationRequired());
        $this->assertModelExists($expense);
        $component->callMountedAction();
        $this->assertModelMissing($expense);
    }

    public function test_distributed_expenses_only_allow_title_notes_and_documents_and_delete_is_blocked(): void
    {
        $charge = PartnerCharge::factory()->create(['paid_amount' => 0]);
        $expense = $charge->expense;
        $original = $expense->getAttributes();
        $this->assertTrue(ExpenseResource::canEdit($expense));
        $page = Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->assertFormFieldIsEnabled('title')
            ->assertFormFieldIsEnabled('notes')
            ->assertFormFieldIsEnabled('incomingAttachments')
            ->assertActionDoesNotExist($this->deleteAction());
        foreach (['amount', 'expense_date', 'due_date', 'distribution_type', 'expense_category_id', 'supplier_id', 'description', 'is_recurring', 'recurrence_end_date'] as $field) {
            $page->assertFormFieldIsDisabled($field);
        }
        try {
            $page->call('mountAction', 'delete', [], ['schemaComponent' => 'content.form-actions'])
                ->call('callMountedAction');
        } catch (ActionNotResolvableException $exception) {
            $this->assertStringContainsString('Action [delete] not found', $exception->getMessage());
        }
        $this->assertModelExists($expense);
        Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->fillForm(['title' => 'Título permitido', 'notes' => 'Notas permitidas'])
            ->set('data.amount', 1)
            ->set('data.description', 'Descripción no permitida')
            ->set('data.status', 'registered')
            ->set('data.funded_amount', 999)
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Título permitido', $expense->refresh()->title);
        $this->assertSame('Notas permitidas', $expense->notes);
        foreach (['amount', 'description', 'status', 'funded_amount', 'distribution_type', 'expense_date', 'due_date', 'expense_category_id', 'supplier_id'] as $field) {
            $this->assertSame($original[$field] ?? null, $expense->getAttributes()[$field] ?? null);
        }
        $this->assertModelExists($charge);
    }

    public function test_reversal_from_edit_uses_existing_service_and_unlocks_registered_editing(): void
    {
        $charge = PartnerCharge::factory()->create(['paid_amount' => 0]);
        $expense = $charge->expense;
        $component = Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->assertActionVisible('reverse_distribution')
            ->mountAction('reverse_distribution');
        $this->assertTrue($component->instance()->getMountedAction()->isConfirmationRequired());
        $component->callMountedAction()
            ->assertNotified('Distribución revertida')
            ->assertActionHidden('reverse_distribution')
            ->assertActionVisible($this->deleteAction())
            ->assertFormFieldIsEnabled('title');
        $this->assertModelMissing($charge);
        $this->assertSame(ExpenseStatus::Registered, $expense->fresh()->status);
    }

    public function test_reversal_with_charge_payment_or_cash_funding_is_rejected_by_existing_domain_service(): void
    {
        $paidCharge = PartnerCharge::factory()->create(['paid_amount' => 1]);
        Livewire::test(EditExpense::class, ['record' => $paidCharge->expense_id])
            ->callAction('reverse_distribution')->assertNotified('No se pudo revertir la distribución');
        $this->assertModelExists($paidCharge);
        $this->assertSame(ExpenseStatus::Distributed, $paidCharge->expense->fresh()->status);
        $fundedCharge = PartnerCharge::factory()->create(['paid_amount' => 0]);
        $fundedCharge->expense->update(['funded_amount' => 1]);
        Livewire::test(EditExpense::class, ['record' => $fundedCharge->expense_id])
            ->callAction('reverse_distribution')->assertNotified('No se pudo revertir la distribución');
        $this->assertModelExists($fundedCharge);
        $this->assertSame(ExpenseStatus::Distributed, $fundedCharge->expense->fresh()->status);
    }

    public function test_cached_page_cannot_execute_delete_or_reversal_after_permission_is_lost(): void
    {
        $registered = Expense::factory()->registered()->create();
        $charge = PartnerCharge::factory()->create(['paid_amount' => 0]);
        $deletePage = Livewire::test(EditExpense::class, ['record' => $registered->id])->mountAction($this->deleteAction());
        $reversePage = Livewire::test(EditExpense::class, ['record' => $charge->expense_id])->mountAction('reverse_distribution');
        $owner = User::factory()->create()->assignRole('propietario');
        $this->actingAs($owner);
        $deletePage->call('callMountedAction');
        $reversePage->call('callMountedAction');
        $this->assertModelExists($registered);
        $this->assertModelExists($charge);
        $this->assertSame(ExpenseStatus::Distributed, $charge->expense->fresh()->status);
        Livewire::test(EditExpense::class, ['record' => $registered->id])->assertForbidden();
    }

    public function test_cached_page_cannot_delete_or_change_financial_fields_after_distribution(): void
    {
        $expense = Expense::factory()->registered()->create(['distribution_type' => 'equal_by_partner']);
        $page = Livewire::test(EditExpense::class, ['record' => $expense->id]);
        $expense->update(['status' => ExpenseStatus::Distributed]);
        $page->call('mountAction', 'delete', [], ['schemaComponent' => 'content.form-actions'])->call('callMountedAction');
        $this->assertModelExists($expense);
        $amount = $expense->amount;
        $page->set('data.amount', 1)->fillForm(['title' => 'Cambio seguro'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame($amount, $expense->refresh()->amount);
        $this->assertSame('Cambio seguro', $expense->title);
        $this->assertSame(ExpenseStatus::Distributed, $expense->fresh()->status);
    }

    public function test_paid_and_cancelled_expenses_are_not_made_deletable(): void
    {
        foreach ([Expense::factory()->paid()->create(), Expense::factory()->cancelled()->create()] as $expense) {
            $this->assertFalse(ExpenseResource::canDelete($expense));
            Livewire::test(EditExpense::class, ['record' => $expense->id])->assertForbidden();
            $this->assertModelExists($expense);
        }
    }
}
