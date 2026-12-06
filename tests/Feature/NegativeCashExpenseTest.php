<?php

namespace Tests\Feature;

use App\Domain\Balances\Services\CashBalanceService;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Services\ExpenseFundingPaymentService;
use App\Filament\Admin\Resources\ExpenseFundingPayments\Pages\ListExpenseFundingPayments;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ListExpenses;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ViewExpense;
use App\Filament\Admin\Resources\ExpenseResource\RelationManagers\FundingCollectionsRelationManager;
use App\Models\Collection;
use App\Models\Expense;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NegativeCashExpenseTest extends TestCase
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

    public function test_quick_payment_shows_negative_cash_warning_and_allows_confirmed_payment(): void
    {
        $expense = Expense::factory()->distributed()->create(['amount' => 100000, 'funded_amount' => 0]);

        $page = Livewire::test(ListExpenses::class)
            ->mountTableAction('register_funding_payment', $expense)
            ->assertFormFieldExists('amount', fn (TextInput $field): bool => $field->isLiveOnBlur())
            ->set('mountedActions.0.data.amount', '50.000')
            ->assertSchemaComponentExists('cash_projection_alert', checkComponentUsing: fn (Callout $alert): bool => $this->isWarningAlert($alert))
            ->assertFormFieldIsVisible('confirm_negative_cash')
            ->callMountedAction()
            ->assertHasFormErrors(['confirm_negative_cash' => 'accepted']);

        $this->assertSame(0.0, (float) $expense->fresh()->funded_amount);

        $page->set('mountedActions.0.data.confirm_negative_cash', true)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(50000.0, (float) $expense->fresh()->funded_amount);
        $this->assertSame(-50000.0, app(CashBalanceService::class)->getAvailableCash());
    }

    public function test_expense_egress_form_can_register_and_edit_with_negative_cash_confirmation(): void
    {
        $expense = Expense::factory()->distributed()->create(['amount' => 100000, 'funded_amount' => 0]);

        $manager = Livewire::test(FundingCollectionsRelationManager::class, [
            'ownerRecord' => $expense,
            'pageClass' => ViewExpense::class,
        ])
            ->mountTableAction('create')
            ->assertFormFieldExists('amount', fn (TextInput $field): bool => $field->isLiveOnBlur())
            ->set('mountedActions.0.data.amount', '50.000')
            ->assertSchemaComponentExists('cash_projection_alert', checkComponentUsing: fn (Callout $alert): bool => $this->isWarningAlert($alert))
            ->assertFormFieldIsVisible('confirm_negative_cash')
            ->callMountedAction()
            ->assertHasFormErrors(['confirm_negative_cash' => 'accepted']);

        $manager->set('mountedActions.0.data.confirm_negative_cash', true)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $payment = $expense->fundingCollections()->sole();
        $this->assertSame(-50000.0, app(CashBalanceService::class)->getAvailableCash());

        $manager->mountTableAction('edit', $payment)
            ->assertFormFieldExists('amount', fn (TextInput $field): bool => $field->isLiveOnBlur())
            ->set('mountedActions.0.data.amount', '100.000')
            ->assertSchemaComponentExists('cash_projection_alert', checkComponentUsing: fn (Callout $alert): bool => $this->isWarningAlert($alert))
            ->assertFormFieldIsVisible('confirm_negative_cash')
            ->set('mountedActions.0.data.confirm_negative_cash', true)
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(100000.0, (float) $payment->fresh()->amount);
        $this->assertSame(ExpenseStatus::Paid, $expense->fresh()->status);
        $this->assertSame(-100000.0, app(CashBalanceService::class)->getAvailableCash());
    }

    public function test_egress_list_registration_displays_confirmation_and_saves_negative_cash(): void
    {
        $expense = Expense::factory()->distributed()->create(['amount' => 100000, 'funded_amount' => 0]);

        $page = Livewire::test(ListExpenseFundingPayments::class)
            ->mountTableAction('register_outflow')
            ->assertFormFieldExists('amount', fn (TextInput $field): bool => $field->isLiveOnBlur())
            ->set('mountedActions.0.data.expense_id', $expense->id)
            ->set('mountedActions.0.data.amount', '50.000')
            ->assertSchemaComponentExists('cash_projection_alert', checkComponentUsing: fn (Callout $alert): bool => $this->isWarningAlert($alert))
            ->assertFormFieldIsVisible('confirm_negative_cash')
            ->callMountedAction()
            ->assertHasFormErrors(['confirm_negative_cash' => 'accepted']);

        $this->assertSame(0, $expense->fundingCollections()->count());

        $page->set('mountedActions.0.data.confirm_negative_cash', true)
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Egreso registrado correctamente');

        $this->assertSame(50000.0, (float) $expense->fresh()->funded_amount);
        $this->assertSame(-50000.0, app(CashBalanceService::class)->getAvailableCash());
    }

    public function test_egress_list_edit_displays_confirmation_and_saves_negative_cash(): void
    {
        $expense = Expense::factory()->distributed()->create(['amount' => 100000, 'funded_amount' => 0]);
        $payment = app(ExpenseFundingPaymentService::class)->register(
            expense: $expense,
            amount: 50000,
            paymentDate: now()->toDateString(),
            allowNegativeCash: true,
        );

        $page = Livewire::test(ListExpenseFundingPayments::class)
            ->mountTableAction('edit_outflow', $payment)
            ->assertFormFieldExists('amount', fn (TextInput $field): bool => $field->isLiveOnBlur())
            ->set('mountedActions.0.data.amount', '100.000')
            ->assertSchemaComponentExists('cash_projection_alert', checkComponentUsing: fn (Callout $alert): bool => $this->isWarningAlert($alert))
            ->assertFormFieldIsVisible('confirm_negative_cash')
            ->callMountedAction()
            ->assertHasFormErrors(['confirm_negative_cash' => 'accepted']);

        $page->set('mountedActions.0.data.confirm_negative_cash', true)
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Egreso actualizado correctamente');

        $this->assertSame(100000.0, (float) $payment->fresh()->amount);
        $this->assertSame(-100000.0, app(CashBalanceService::class)->getAvailableCash());
    }

    public function test_egress_list_allows_using_exact_cash_balance_without_confirmation(): void
    {
        Collection::factory()->create([
            'amount' => 50000,
            'applied_amount' => 0,
            'unapplied_amount' => 50000,
            'status' => 'pending_application',
        ]);
        $expense = Expense::factory()->distributed()->create(['amount' => 100000, 'funded_amount' => 0]);

        Livewire::test(ListExpenseFundingPayments::class)
            ->mountTableAction('register_outflow')
            ->set('mountedActions.0.data.expense_id', $expense->id)
            ->set('mountedActions.0.data.amount', '50.000')
            ->assertFormFieldIsHidden('confirm_negative_cash')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Egreso registrado correctamente');

        $this->assertSame(0.0, app(CashBalanceService::class)->getAvailableCash());
    }

    private function isWarningAlert(Callout $alert): bool
    {
        $html = $alert->toEmbeddedHtml();

        return $alert->getStatus() === 'warning'
            && $alert->getColor() === 'warning'
            && str_contains($html, 'fi-color-warning')
            && str_contains($html, '<svg');
    }
}
