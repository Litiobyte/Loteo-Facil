<?php

namespace Tests\Feature\Owner;

use App\Domain\Statements\Services\PartnerStatementService;
use App\Filament\Owner\Pages\Dashboard;
use App\Filament\Owner\Pages\EstadoDeCuenta;
use App\Filament\Owner\Resources\Cobros\MisCobrosResource;
use App\Filament\Owner\Resources\Cobros\Pages\ListMisCobros;
use App\Filament\Owner\Widgets\NextCollectionEstimateWidget;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use App\Support\OwnerChargePresentation;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ChargeConceptPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_screens_and_export_show_expense_concept_and_category_without_changing_records(): void
    {
        Role::findOrCreate('propietario', 'web');
        Filament::setCurrentPanel(Filament::getPanel('owner'));
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $owner = Propietario::factory()->create(['user_id' => $user->id]);
        $expense = Expense::factory()->create([
            'title' => 'Reparación <portón>',
            'expense_date' => '2026-01-15',
            'due_date' => null,
            'expense_category_id' => ExpenseCategory::factory()->state(['name' => '=Servicios comunes']),
        ]);
        $charge = PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'expense_id' => $expense->id,
            'description' => 'Cobro de categoría anterior - 2026-01',
            'due_date' => now()->addMonthNoOverflow()->startOfMonth()->addDays(3),
        ]);
        $other = PartnerCharge::factory()->create();
        $expected = 'Cobro por Reparación <portón> - 2026-01';
        $this->actingAs($user);

        foreach ([
            MisCobrosResource::getUrl(),
            MisCobrosResource::getUrl('view', ['record' => $charge]),
            EstadoDeCuenta::getUrl(),
            Dashboard::getUrl(),
        ] as $url) {
            $this->get($url)->assertOk()
                ->assertSeeInOrder([$expected, '=Servicios comunes'])
                ->assertDontSee($charge->description)
                ->assertDontSee('<portón>', false);
        }

        Livewire::test(NextCollectionEstimateWidget::class)
            ->assertSeeInOrder([$expected, '=Servicios comunes']);
        Livewire::test(EstadoDeCuenta::class)
            ->searchTable('Reparación')
            ->assertCanSeeTableRecords([$charge])
            ->assertCanNotSeeTableRecords([$other]);
        $page = Livewire::test(ListMisCobros::class)
            ->searchTable('Reparación')
            ->assertCanSeeTableRecords([$charge])
            ->assertCanNotSeeTableRecords([$other]);
        $csv = TestResponse::fromBaseResponse($page->instance()->exportCsv())->streamedContent();
        $this->assertStringContainsString($expected, $csv);
        $this->assertStringContainsString("'=Servicios comunes", $csv);
        $this->assertStringNotContainsString($charge->description, $csv);

        $statement = app(PartnerStatementService::class)->generateStatement($owner);
        $original = $statement['timeline']->firstWhere('related_id', $charge->id);
        $this->assertSame($charge->description, $original['description']);
        $this->assertSame($charge->description, $charge->fresh()->description);
    }

    public function test_presentation_handles_missing_data_and_consolidations_without_queries_or_mutation(): void
    {
        $expense = new Expense(['title' => 'Mantención', 'expense_date' => '2026-02-01']);
        $expense->setRelation('category', null);
        $charge = new PartnerCharge(['description' => 'Descripción original']);
        $charge->id = 12;
        $charge->setRelation('expense', $expense);
        $original = $charge->getAttributes();
        $timeline = collect([['type' => 'charge', 'related_id' => 12, 'description' => 'Descripción original']]);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->assertSame('Cobro por Mantención - 2026-02', OwnerChargePresentation::concept($charge));
        $this->assertSame('Sin categoría', OwnerChargePresentation::category($charge));
        $projected = OwnerChargePresentation::timeline($timeline, collect([$charge]));
        $this->assertSame('Cobro por Mantención - 2026-02', $projected->first()['description']);
        $this->assertSame('Descripción original', $timeline->first()['description']);
        $this->assertSame($original, $charge->getAttributes());

        $charge->charge_type = 'balance_consolidation';
        $charge->description = 'Saldo febrero 2026';
        $this->assertSame('Saldo febrero 2026', OwnerChargePresentation::concept($charge));
        $this->assertNull(OwnerChargePresentation::category($charge));

        $charge->charge_type = 'distribution';
        $charge->setRelation('expense', null);
        $this->assertSame('Saldo febrero 2026', OwnerChargePresentation::concept($charge));
        $this->assertNull(OwnerChargePresentation::category($charge));
        $charge->description = ' ';
        $this->assertSame('Cobro #12', OwnerChargePresentation::concept($charge));

        $charge->setRelation('expense', $expense);
        $expense->expense_date = null;
        $this->assertSame('Cobro por Mantención', OwnerChargePresentation::concept($charge));
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();
    }
}
