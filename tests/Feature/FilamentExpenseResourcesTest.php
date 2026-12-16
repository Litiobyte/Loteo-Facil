<?php

namespace Tests\Feature;

use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Services\ChargeGenerationService;
use App\Filament\Admin\Resources\AccountingPeriods\AccountingPeriodResource;
use App\Filament\Admin\Resources\CollectionResource;
use App\Filament\Admin\Resources\ExpenseCategoryResource;
use App\Filament\Admin\Resources\ExpenseFundingPayments\ExpenseFundingPaymentResource;
use App\Filament\Admin\Resources\ExpenseResource;
use App\Filament\Admin\Resources\ExpenseResource\Pages\CreateExpense;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ListExpenses;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ViewExpense;
use App\Filament\Admin\Resources\ExpenseResource\RelationManagers\FundingCollectionsRelationManager;
use App\Filament\Admin\Resources\PartnerChargeResource;
use App\Filament\Admin\Resources\SupplierResource;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\HistoricalExternalIdentity;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\PanelRegistry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FilamentExpenseResourcesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_reverse_distribution_and_then_delete_the_expense(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $charge = PartnerCharge::factory()->create();
        $expense = $charge->expense;

        Livewire::test(ListExpenses::class)
            ->assertTableActionVisible('reverse_distribution', $expense)
            ->callTableAction('reverse_distribution', $expense)
            ->assertNotified('Distribución revertida')
            ->assertTableActionHidden('reverse_distribution', $expense->fresh())
            ->callTableAction('delete', $expense);

        $this->assertModelMissing($charge);
        $this->assertModelMissing($expense);
    }

    public function test_reversal_action_reports_payment_block_without_deleting_charges(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $charge = PartnerCharge::factory()->create(['paid_amount' => 1]);

        Livewire::test(ListExpenses::class)
            ->callTableAction('reverse_distribution', $charge->expense)
            ->assertNotified('No se pudo revertir la distribución');

        $this->assertModelExists($charge);
        $this->assertSame(ExpenseStatus::Distributed, $charge->expense->fresh()->status);
    }

    public function test_owner_cannot_access_expense_reversal_actions(): void
    {
        Role::findOrCreate('propietario', 'web');
        $owner = User::factory()->create();
        $owner->assignRole('propietario');
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $charge = PartnerCharge::factory()->create();

        Livewire::test(ListExpenses::class)->assertForbidden();

        $this->assertModelExists($charge);
        $this->assertSame(ExpenseStatus::Distributed, $charge->expense->fresh()->status);
    }

    public function test_admin_cannot_reverse_a_historical_distribution(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $charge = PartnerCharge::factory()->create();
        HistoricalExternalIdentity::query()->create([
            'community_scope' => 'default', 'source' => 'test', 'movement_type' => 'expense_charge',
            'external_id' => 'historical', 'identifiable_type' => $charge->getMorphClass(), 'identifiable_id' => $charge->id,
        ]);

        Livewire::test(ListExpenses::class)
            ->callTableAction('reverse_distribution', $charge->expense)
            ->assertNotified('No se pudo revertir la distribución');

        $this->assertModelExists($charge);
        $this->assertSame(ExpenseStatus::Distributed, $charge->expense->fresh()->status);
    }

    public function test_super_admin_can_reverse_a_historical_distribution(): void
    {
        Role::findOrCreate('super_admin', 'web');
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');
        $this->actingAs($superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $charge = PartnerCharge::factory()->create();
        $identity = HistoricalExternalIdentity::query()->create([
            'community_scope' => 'default', 'source' => 'test', 'movement_type' => 'expense_charge',
            'external_id' => 'historical', 'identifiable_type' => $charge->getMorphClass(), 'identifiable_id' => $charge->id,
        ]);
        $expense = $charge->expense;

        Livewire::test(ListExpenses::class)
            ->callTableAction('reverse_distribution', $expense)
            ->assertNotified('Distribución revertida');

        $this->assertModelMissing($charge);
        $this->assertModelMissing($identity);
        $this->assertSame(ExpenseStatus::Registered, $expense->fresh()->status);
        $this->assertStringContainsString('Corrección histórica auditada', $expense->fresh()->notes);
    }

    public function test_recurring_form_creates_series_and_future_actions_delegate(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $category = ExpenseCategory::factory()->create();

        Livewire::test(CreateExpense::class)
            ->fillForm([
                'title' => 'Serie UI',
                'expense_category_id' => $category->id,
                'amount' => 1000,
                'expense_date' => '2026-01-10',
                'due_date' => '2026-01-20',
                'distribution_type' => 'equal_by_partner',
                'is_recurring' => true,
                'recurrence_end_date' => '2026-03-10',
            ])->call('create')->assertHasNoFormErrors();

        // La cabeza de la serie guarda el título con el sufijo del mes (ej. "Serie UI - Enero 26").
        $head = Expense::query()
            ->where('title', 'Serie UI - Enero 26')
            ->whereNull('parent_expense_id')
            ->firstOrFail();
        $this->assertTrue($head->is_recurring);
        $this->assertSame('2026-03-10', $head->recurrence_end_date->toDateString());
        $this->assertCount(2, $head->children);

        Livewire::test(ListExpenses::class)
            ->callTableAction('edit_future_instances', $head, ['amount' => 2000, 'due_date' => '2026-04-20', 'notes' => 'Ajuste'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('2000.00', $head->children()->first()->amount);
        $this->assertSame('1000.00', $head->fresh()->amount);

        Livewire::test(ListExpenses::class)
            ->callTableAction('cancel_future_instances', $head);
        $this->assertSame(2, $head->children()->where('status', ExpenseStatus::Cancelled)->count());

        Livewire::test(CreateExpense::class)
            ->fillForm([
                'title' => 'Serie inválida',
                'expense_category_id' => $category->id,
                'amount' => 1000,
                'expense_date' => '2026-01-10',
                'distribution_type' => 'equal_by_partner',
                'is_recurring' => true,
                'recurrence_end_date' => '2027-01-10',
            ])->call('create')->assertHasFormErrors(['recurrence_end_date']);
        $this->assertDatabaseMissing('expenses', ['title' => 'Serie inválida']);
    }

    public function test_manual_distribution_cannot_be_created_when_the_sum_does_not_match_the_expense(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $category = ExpenseCategory::factory()->create();
        $owners = Propietario::factory()->count(2)->create();

        Livewire::test(CreateExpense::class)
            ->fillForm([
                'title' => 'Gasto manual inválido',
                'expense_category_id' => $category->id,
                'amount' => 1000,
                'expense_date' => '2026-01-10',
                'distribution_type' => 'manual',
                'manual_distribution' => [
                    ['propietario_id' => $owners[0]->id, 'amount' => 600],
                    ['propietario_id' => $owners[1]->id, 'amount' => 300],
                ],
            ])
            ->assertSee('Faltan')
            ->call('create')
            ->assertHasFormErrors(['manual_distribution']);

        $this->assertDatabaseMissing('expenses', ['title' => 'Gasto manual inválido']);
    }

    public function test_manual_distribution_can_be_created_when_the_sum_matches_the_expense(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $category = ExpenseCategory::factory()->create();
        $owners = Propietario::factory()->count(2)->create();

        Livewire::test(CreateExpense::class)
            ->fillForm([
                'title' => 'Gasto manual válido',
                'expense_category_id' => $category->id,
                'amount' => 1000,
                'expense_date' => '2026-01-10',
                'distribution_type' => 'manual',
                'manual_distribution' => [
                    ['propietario_id' => $owners[0]->id, 'amount' => 600],
                    ['propietario_id' => $owners[1]->id, 'amount' => 400],
                ],
            ])
            ->assertSee('Coincide con el gasto')
            ->call('create')
            ->assertHasNoFormErrors();

        $expense = Expense::query()->where('title', 'Gasto manual válido')->firstOrFail();
        $this->assertSame('1000.00', $expense->amount);
        $this->assertSame('manual', $expense->distribution_type->value);
        $this->assertCount(2, $expense->manual_distribution);
    }

    public function test_expense_resources_are_restricted_to_admin_and_super_admin_roles(): void
    {
        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('propietario', 'web');

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $owner = User::factory()->create();
        $owner->assignRole('propietario');

        $this->actingAs($superAdmin);
        $this->assertTrue(ExpenseCategoryResource::canAccess());
        $this->assertTrue(ExpenseResource::canAccess());

        $this->actingAs($admin);
        $this->assertTrue(ExpenseCategoryResource::canAccess());
        $this->assertTrue(ExpenseResource::canAccess());

        $this->actingAs($owner);
        $this->assertFalse(ExpenseCategoryResource::canAccess());
        $this->assertFalse(ExpenseResource::canAccess());
    }

    public function test_registered_and_distributed_expenses_can_be_edited_but_only_registered_can_be_deleted(): void
    {
        Role::findOrCreate('admin', 'web');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $registeredExpense = Expense::factory()->registered()->create();
        $distributedExpense = Expense::factory()->distributed()->create();
        $cancelledExpense = Expense::factory()->cancelled()->create();

        $this->actingAs($admin);

        $this->assertTrue(ExpenseResource::canEdit($registeredExpense));
        $this->assertTrue(ExpenseResource::canDelete($registeredExpense));

        $this->assertTrue(ExpenseResource::canEdit($distributedExpense));
        $this->assertFalse(ExpenseResource::canDelete($distributedExpense));

        $this->assertFalse(ExpenseResource::canEdit($cancelledExpense));
        $this->assertFalse(ExpenseResource::canDelete($cancelledExpense));
    }

    public function test_category_delete_is_blocked_when_it_has_associated_expenses(): void
    {
        Role::findOrCreate('admin', 'web');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $categoryWithExpense = ExpenseCategory::factory()->create();
        Expense::factory()->create([
            'expense_category_id' => $categoryWithExpense->id,
            'status' => ExpenseStatus::Registered,
        ]);

        $emptyCategory = ExpenseCategory::factory()->create();

        $this->actingAs($admin);

        $this->assertFalse(ExpenseCategoryResource::canDelete($categoryWithExpense));
        $this->assertTrue(ExpenseCategoryResource::canDelete($emptyCategory));
    }

    public function test_admin_panel_registers_expense_resources(): void
    {
        $resources = app(PanelRegistry::class)->get('admin')->getResources();

        $this->assertContains(
            ExpenseCategoryResource::class,
            $resources,
        );
        $this->assertContains(
            ExpenseResource::class,
            $resources,
        );
        $this->assertContains(
            ExpenseFundingPaymentResource::class,
            $resources,
        );
    }

    public function test_financial_navigation_groups_and_order_are_configured_as_expected(): void
    {
        $this->assertSame('Finanzas', PartnerChargeResource::getNavigationGroup());
        $this->assertSame('Configuración', ExpenseCategoryResource::getNavigationGroup());
        $this->assertSame('Finanzas', ExpenseResource::getNavigationGroup());
        $this->assertSame('Finanzas', CollectionResource::getNavigationGroup());
        $this->assertSame('Finanzas', ExpenseFundingPaymentResource::getNavigationGroup());
        $this->assertSame('Finanzas', AccountingPeriodResource::getNavigationGroup());

        $this->assertSame(20, PartnerChargeResource::getNavigationSort());
        $this->assertSame(20, ExpenseCategoryResource::getNavigationSort());
        $this->assertSame(10, ExpenseResource::getNavigationSort());
        $this->assertSame(40, CollectionResource::getNavigationSort());
        $this->assertSame(50, ExpenseFundingPaymentResource::getNavigationSort());

        $this->assertSame('Finanzas', AccountingPeriodResource::getNavigationGroup());
        $this->assertSame(60, AccountingPeriodResource::getNavigationSort());
        $this->assertSame('Finanzas', SupplierResource::getNavigationGroup());
        $this->assertSame(70, SupplierResource::getNavigationSort());

        $resources = [
            ExpenseResource::class,
            PartnerChargeResource::class,
            CollectionResource::class,
            ExpenseFundingPaymentResource::class,
            AccountingPeriodResource::class,
            SupplierResource::class,
        ];
        usort($resources, fn (string $a, string $b): int => $a::getNavigationSort() <=> $b::getNavigationSort());

        $this->assertSame([
            'Gastos', 'Cobros', 'Recaudaciones', 'Egresos', 'Cierres contables', 'Proveedores',
        ], array_map(fn (string $resource): string => $resource::getNavigationLabel(), $resources));
    }

    public function test_view_expense_page_includes_funding_collections_relation_manager(): void
    {
        $page = app(ViewExpense::class);
        $relationManagers = $page->getRelationManagers();

        $this->assertContains(FundingCollectionsRelationManager::class, $relationManagers);
    }

    public function test_can_duplicate_a_registered_expense(): void
    {
        $expense = Expense::factory()->registered()->create([
            'title' => 'Contador mensual',
            'amount' => 100000,
            'expense_date' => Carbon::parse('2026-05-05'),
            'due_date' => Carbon::parse('2026-05-20'),
        ]);

        $duplicate = ExpenseResource::duplicateExpense($expense, [
            'expense_date' => '2026-06-05',
            'due_date' => '2026-06-20',
            'amount' => 100000,
        ]);

        $this->assertModelExists($duplicate);
        $this->assertNotSame($expense->id, $duplicate->id);
        $this->assertSame('Contador mensual', $duplicate->title);
        $this->assertSame(ExpenseStatus::Registered, $duplicate->status);
        $this->assertSame('2026-06-05', $duplicate->expense_date->toDateString());
        $this->assertSame('2026-06-20', $duplicate->due_date?->toDateString());
    }

    public function test_can_duplicate_a_distributed_expense(): void
    {
        $expense = Expense::factory()->distributed()->create([
            'title' => 'Licencia software anualizada',
            'amount' => 250000,
            'expense_date' => Carbon::parse('2026-04-10'),
            'due_date' => Carbon::parse('2026-05-10'),
        ]);

        $duplicate = ExpenseResource::duplicateExpense($expense, [
            'expense_date' => '2026-05-10',
            'due_date' => null,
            'amount' => 270000,
        ]);

        $this->assertModelExists($duplicate);
        $this->assertNotSame($expense->id, $duplicate->id);
        $this->assertSame(ExpenseStatus::Registered, $duplicate->status);
        $this->assertSame('2026-05-10', $duplicate->expense_date->toDateString());
        $this->assertSame('270000.00', $duplicate->amount);
    }

    public function test_bulk_duplication_creates_three_expenses(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));

        $targetMonth = now()->startOfMonth()->subMonthNoOverflow();
        $sourceMonth = $targetMonth->copy()->subMonthNoOverflow();

        $records = Collection::make([
            Expense::factory()->registered()->create([
                'title' => 'Contador',
                'amount' => 100000,
                'expense_date' => $sourceMonth->copy()->setDay(1),
                'due_date' => null,
            ]),
            Expense::factory()->distributed()->create([
                'title' => 'Administración',
                'amount' => 200000,
                'expense_date' => $sourceMonth->copy()->setDay(2),
                'due_date' => null,
            ]),
            Expense::factory()->cancelled()->create([
                'title' => 'Software',
                'amount' => 300000,
                'expense_date' => $sourceMonth->copy()->setDay(3),
                'due_date' => null,
            ]),
        ]);

        $result = ExpenseResource::duplicateExpensesForMonth($records, [
            'target_month' => $targetMonth->toDateString(),
            'amount_mode' => 'keep',
        ]);

        $this->assertSame(3, $result['created']);
        $this->assertSame(0, $result['warnings']);

        $this->assertSame(6, Expense::query()->count());
        $this->assertSame(4, Expense::query()->where('status', ExpenseStatus::Registered)->count());
        $this->assertDatabaseHas('expenses', [
            'title' => 'Contador',
            'expense_date' => $targetMonth->copy()->setDay(1)->format('Y-m-d 00:00:00'),
            'status' => ExpenseStatus::Registered->value,
        ]);
    }

    public function test_admin_can_view_expenses_index_page_with_charges_count(): void
    {
        Role::findOrCreate('super_admin', 'web');

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $expense = Expense::factory()->distributed()->create();
        PartnerCharge::factory()->create(['expense_id' => $expense->id]);

        $this->actingAs($superAdmin);

        $this->get('/admin/expenses')->assertOk();
    }

    public function test_bulk_cancellation_and_deletion_only_process_registered_expenses(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $registered = Expense::factory()->registered()->create();
        $distributed = Expense::factory()->distributed()->create();
        $paid = Expense::factory()->paid()->create();
        $cancelled = Expense::factory()->cancelled()->create();

        Livewire::test(ListExpenses::class)
            ->callTableBulkAction('cancel_selected_expenses', [$registered, $distributed, $paid, $cancelled])
            ->assertHasNoTableActionErrors()
            ->assertNotified();

        $this->assertSame(ExpenseStatus::Cancelled, $registered->fresh()->status);
        $this->assertSame(ExpenseStatus::Distributed, $distributed->fresh()->status);
        $this->assertSame(ExpenseStatus::Paid, $paid->fresh()->status);
        $this->assertSame(ExpenseStatus::Cancelled, $cancelled->fresh()->status);

        $deletable = Expense::factory()->registered()->create();

        Livewire::test(ListExpenses::class)
            ->callTableBulkAction('delete_selected_expenses', [$deletable, $registered, $distributed, $paid])
            ->assertHasNoTableActionErrors();

        $this->assertModelMissing($deletable);
        $this->assertModelExists($registered);
        $this->assertModelExists($distributed);
        $this->assertModelExists($paid);
    }

    public function test_bulk_distribution_skips_other_states_and_continues_after_a_service_error(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $failed = Expense::factory()->registered()->create();
        $successful = Expense::factory()->registered()->create();
        $distributed = Expense::factory()->distributed()->create();

        $this->mock(ChargeGenerationService::class, function ($mock) use ($failed, $successful): void {
            $mock->shouldReceive('generateChargesFromExpense')
                ->once()
                ->withArgs(fn (Expense $expense): bool => $expense->is($failed))
                ->andThrow(new \DomainException('Distribution impossible'));
            $mock->shouldReceive('generateChargesFromExpense')
                ->once()
                ->withArgs(fn (Expense $expense): bool => $expense->is($successful))
                ->andReturnUsing(function (Expense $expense): \Illuminate\Support\Collection {
                    $expense->update(['status' => ExpenseStatus::Distributed]);

                    return collect();
                });
        });

        Livewire::test(ListExpenses::class)
            ->callTableBulkAction('distribute_selected_expenses', [$failed, $successful, $distributed])
            ->assertHasNoTableActionErrors()
            ->assertNotified('1 gastos distribuidos; 2 omitidos');

        $this->assertSame(ExpenseStatus::Registered, $failed->fresh()->status);
        $this->assertSame(ExpenseStatus::Distributed, $successful->fresh()->status);
        $this->assertSame(ExpenseStatus::Distributed, $distributed->fresh()->status);
    }
}
