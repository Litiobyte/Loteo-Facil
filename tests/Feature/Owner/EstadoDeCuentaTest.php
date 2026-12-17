<?php

namespace Tests\Feature\Owner;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Filament\Owner\Pages\EstadoDeCuenta;
use App\Filament\Owner\Resources\Cobros\MisCobrosResource;
use App\Filament\Owner\Resources\Collections\MyCollectionsResource;
use App\Models\Collection;
use App\Models\Expense;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use App\Support\OwnerChargePresentation;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Number;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EstadoDeCuentaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('propietario', 'web');
        Filament::setCurrentPanel(Filament::getPanel('owner'));
    }

    public function test_statement_design_renders_real_data_without_exposing_other_owners(): void
    {
        [$user, $owner] = $this->createOwner();
        $charge = PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'description' => 'Mantención de mi comunidad',
            'amount' => 15000,
            'paid_amount' => 0,
            'due_date' => today()->subDays(3),
        ]);
        PartnerCharge::factory()->create(['description' => 'Obligación privada de otro propietario']);

        $this->actingAs($user)->get(EstadoDeCuenta::getUrl())
            ->assertOk()
            ->assertSee('Mi estado de cuenta')
            ->assertDontSee('Estado de cuenta ·')
            ->assertDontSee('fi-header-heading', false)
            ->assertSee('Saldo pendiente actual')
            ->assertSee(OwnerChargePresentation::concept($charge))
            ->assertSee('Mis movimientos')
            ->assertSee('fi-pagination', false)
            ->assertDontSee('Ver todos los cobros')
            ->assertDontSee('Tienes 1 cobros vencidos')
            ->assertSee('Comparación mes a mes')
            ->assertDontSee('Desglose por categoría')
            ->assertSee('Imprimir / PDF')
            ->assertSee("root.classList.remove('dark')", false)
            ->assertSee('color-scheme: light !important', false)
            ->assertSee('print-color-adjust: exact', false)
            ->assertSee('.fi-main-ctn { display: block !important', false)
            ->assertSee('.os-table tr, .os-sumline, .owner-statement .fi-ta-row { break-inside: avoid; }', false)
            ->assertDontSee('Obligación privada de otro propietario')
            ->assertDontSee('Maqueta demostrativa');
    }

    public function test_date_filter_changes_history_but_keeps_current_pending_charges(): void
    {
        [$user, $owner] = $this->createOwner();
        $charge = PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'amount' => 15000,
            'expense_id' => Expense::factory()->state(['due_date' => null]),
            'imputation_date' => today()->subMonthsNoOverflow(2),
            'paid_amount' => 0,
            'due_date' => today()->subMonths(2),
            'created_at' => now()->subMonths(2),
        ]);
        PartnerCharge::factory()->create();
        Collection::factory()->create([
            'propietario_id' => $owner->id, 'amount' => 5000,
            'collection_date' => today(), 'status' => CollectionStatus::PendingApplication,
        ]);
        Collection::factory()->create([
            'propietario_id' => $owner->id, 'amount' => 9000,
            'collection_date' => today(), 'status' => CollectionStatus::Cancelled,
        ]);
        Collection::factory()->create([
            'propietario_id' => $owner->id, 'amount' => 7000,
            'collection_date' => today()->subMonths(2),
        ]);
        $this->actingAs($user);

        Livewire::test(EstadoDeCuenta::class)
            ->call('setQuickFilter', 'this_month')
            ->assertViewHas('periodPaid', 5000.0)
            ->assertViewHas('pendingCharges', fn ($charges): bool => $charges->contains('id', $charge->id))
            ->assertViewHas('timeline', fn ($timeline): bool => ! $timeline->contains(fn ($event): bool => $event['type'] === 'charge' && $event['related_id'] === $charge->id))
            ->assertSee('Estos saldos son actuales y no cambian al filtrar el historial.');
    }

    public function test_empty_statement_renders_without_overdue_notice(): void
    {
        [$user] = $this->createOwner();

        $this->actingAs($user)->get(EstadoDeCuenta::getUrl())
            ->assertOk()
            ->assertSee('Sin movimientos en el período seleccionado.')
            ->assertSee('Total por pagar')
            ->assertDontSee('Ver cobro vencido');
    }

    public function test_page_returns_null_statement_when_user_has_no_propietario(): void
    {
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $this->actingAs($user);

        $page = new EstadoDeCuenta;
        $data = $this->invokeProtectedMethod($page, 'getViewData');

        $this->assertNull($data['statement']);
    }

    public function test_page_returns_statement_for_authenticated_owner(): void
    {
        [$user, $owner] = $this->createOwner();
        PartnerCharge::factory()->create(['propietario_id' => $owner->id]);
        Collection::factory()->create(['propietario_id' => $owner->id]);

        $this->actingAs($user);

        $page = new EstadoDeCuenta;
        $data = $this->invokeProtectedMethod($page, 'getViewData');

        $this->assertNotNull($data['statement']);
        $this->assertSame($owner->id, $data['statement']['owner']['id']);
    }

    public function test_debt_by_category_only_includes_positive_remaining_amounts(): void
    {
        [$user, $owner] = $this->createOwner();

        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'remaining_amount' => 50000,
            'status' => ChargeStatus::Pending->value,
        ]);
        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'remaining_amount' => 0,
            'status' => ChargeStatus::Paid->value,
        ]);

        $this->actingAs($user);

        $page = new EstadoDeCuenta;
        $data = $this->invokeProtectedMethod($page, 'getViewData');

        $this->assertGreaterThan(0, $data['debtByCategory']->sum());
    }

    public function test_pending_charges_collection_only_contains_pending_and_partial(): void
    {
        [$user, $owner] = $this->createOwner();

        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'status' => ChargeStatus::Pending->value]);
        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'status' => ChargeStatus::Partial->value]);
        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'status' => ChargeStatus::Paid->value]);

        $this->actingAs($user);

        $page = new EstadoDeCuenta;
        $data = $this->invokeProtectedMethod($page, 'getViewData');

        $this->assertCount(2, $data['pendingCharges']);
    }

    public function test_quick_filters_set_expected_date_ranges(): void
    {
        $page = new EstadoDeCuenta;

        $page->setQuickFilter('this_month');
        $this->assertNotNull($page->desde);
        $this->assertNotNull($page->hasta);

        $page->setQuickFilter('all');
        $this->assertNull($page->desde);
        $this->assertNull($page->hasta);
    }

    public function test_month_comparison_contains_three_months(): void
    {
        [$user] = $this->createOwner();
        $this->actingAs($user);

        $page = new EstadoDeCuenta;
        $page->mount();

        $this->assertCount(3, $page->monthComparison);
    }

    public function test_month_chart_is_in_the_summary_column_before_help(): void
    {
        [$user] = $this->createOwner();

        $response = $this->actingAs($user)->get(EstadoDeCuenta::getUrl())
            ->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $headings = $xpath->query('//aside[contains(@class, "os-column")]//h2');

        $this->assertSame([
            '¿Cómo se calcula mi saldo?',
            'Comparación mes a mes',
            '¿Necesitas ayuda?',
        ], array_map(fn (\DOMNode $heading): string => $heading->textContent, iterator_to_array($headings)));
    }

    public function test_month_comparison_renders_vertical_bars_only_for_owner_charges_and_payments(): void
    {
        [$user, $owner] = $this->createOwner();
        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'amount' => 1000,
            'imputation_date' => today(),
        ]);
        Collection::factory()->create([
            'propietario_id' => $owner->id,
            'amount' => 3000,
            'collection_date' => today(),
        ]);
        PartnerCharge::factory()->create(['amount' => 90000, 'imputation_date' => today()]);
        Collection::factory()->create(['amount' => 80000, 'collection_date' => today()]);
        $this->actingAs($user);

        Livewire::test(EstadoDeCuenta::class)
            ->assertViewHas('monthComparison', fn (array $months): bool => count($months) === 3
                && $months[2]['charges'] === 1000.0
                && $months[2]['collections'] === 3000.0
                && $months[2]['balance'] === -2000.0)
            ->assertSee('Gráfico de barras verticales de cobros y pagos del propietario')
            ->assertSeeHtml('height: 33.3333%;')
            ->assertSeeHtml('height: 100%;')
            ->assertSee(Number::currency(1000, 'CLP', locale: 'es_CL'))
            ->assertSee(Number::currency(3000, 'CLP', locale: 'es_CL'))
            ->assertDontSee('Diferencia monetaria')
            ->assertDontSee('Tendencia:')
            ->assertDontSee(Number::currency(90000, 'CLP', locale: 'es_CL'))
            ->assertDontSee(Number::currency(80000, 'CLP', locale: 'es_CL'))
            ->call('setQuickFilter', 'this_month')
            ->assertSeeHtml('height: 33.3333%;');
    }

    public function test_empty_month_comparison_renders_zero_bars(): void
    {
        [$user] = $this->createOwner();
        $this->actingAs($user);

        Livewire::test(EstadoDeCuenta::class)
            ->assertSee('Gráfico de barras verticales de cobros y pagos del propietario')
            ->assertSeeHtml('height: 0%;')
            ->assertDontSeeHtml('height: NAN')
            ->assertDontSeeHtml('height: INF');
    }

    public function test_timeline_paginates_all_records_without_a_period_filter(): void
    {
        [$user, $owner] = $this->createOwner();
        PartnerCharge::factory()->count(25)->create(['propietario_id' => $owner->id]);
        Collection::factory()->count(12)->create(['propietario_id' => $owner->id]);

        $this->actingAs($user);

        $page = new EstadoDeCuenta;
        $data = $this->invokeProtectedMethod($page, 'getViewData');

        $this->assertCount(10, $data['timeline']);
        $this->assertSame(37, $data['timeline']->total());
        $this->assertSame(37, $data['movementCount']);
        $this->assertNull($page->desde);
        $this->assertNull($page->hasta);
    }

    public function test_movement_type_and_period_filters_work_together(): void
    {
        [$user, $owner] = $this->createOwner();
        $charge = PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'imputation_date' => today(),
        ]);
        $payment = Collection::factory()->create([
            'propietario_id' => $owner->id,
            'collection_date' => today(),
        ]);
        Collection::factory()->create([
            'propietario_id' => $owner->id,
            'collection_date' => today()->subMonthsNoOverflow(2),
        ]);
        Collection::factory()->create(['collection_date' => today(), 'reference' => 'PRIVATE-PAYMENT']);
        $this->actingAs($user);

        Livewire::test(EstadoDeCuenta::class)
            ->assertSet('movementType', 'all')
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->count() === 3)
            ->call('setQuickFilter', 'this_month')
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->count() === 2)
            ->set('movementType', 'payment')
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->count() === 1 && $timeline->first()['related_id'] === $payment->id && $timeline->first()['type'] === 'payment')
            ->assertDontSee('PRIVATE-PAYMENT')
            ->set('movementType', 'charge')
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->count() === 1 && $timeline->first()['related_id'] === $charge->id && $timeline->first()['type'] === 'charge')
            ->set('movementType', 'all')
            ->call('setQuickFilter', 'all')
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->count() === 3);
    }

    public function test_movement_buttons_are_in_table_header_and_only_filter_movements(): void
    {
        [$user, $owner] = $this->createOwner();
        PartnerCharge::factory()->create(['propietario_id' => $owner->id]);
        Collection::factory()->create(['propietario_id' => $owner->id]);
        $this->actingAs($user);

        $component = Livewire::test(EstadoDeCuenta::class);
        $summary = $component->viewData('resumen');
        $comparison = $component->viewData('monthComparison');
        $paid = $component->viewData('periodPaid');

        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$component->html());
        $xpath = new \DOMXPath($document);
        $buttons = $xpath->query('//section[div/div/h2[text()="Mis movimientos"]]/div[contains(@class, "os-section-head")]/div[@role="group"]/button');
        $this->assertSame(['Todos', 'Cobros', 'Pagos'], array_map(
            fn (\DOMNode $button): string => $button->textContent,
            iterator_to_array($buttons),
        ));
        $this->assertSame(0, $xpath->query('//select[@id="movement-type"]')->length);

        $component->set('movementType', 'payment')
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->count() === 1 && $timeline->first()['type'] === 'payment')
            ->assertViewHas('resumen', $summary)
            ->assertViewHas('monthComparison', $comparison)
            ->assertViewHas('periodPaid', $paid);
    }

    public function test_movements_show_signed_amounts_debt_effect_and_detail_links(): void
    {
        [$user, $owner] = $this->createOwner();
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id]);
        $payment = Collection::factory()->create(['propietario_id' => $owner->id]);
        $this->actingAs($user);

        Livewire::test(EstadoDeCuenta::class)
            ->assertSeeHtml('os-charge-amount">+ ')
            ->assertSeeHtml('os-payment-amount">− ')
            ->assertSee('Aumenta la deuda')
            ->assertSee('Reduce la deuda')
            ->assertSeeHtml('class="os-movement-row"')
            ->assertSeeHtml('.os-movement-row .os-link::after')
            ->assertSeeHtml('href="'.MisCobrosResource::getUrl('view', ['record' => $charge]).'"')
            ->assertSeeHtml('href="'.MyCollectionsResource::getUrl('view', ['record' => $payment]).'"');
    }

    public function test_pagination_navigation_page_size_and_filter_resets(): void
    {
        [$user, $owner] = $this->createOwner();
        PartnerCharge::factory()->count(26)->create([
            'propietario_id' => $owner->id,
            'imputation_date' => today(),
        ]);
        $this->actingAs($user);

        Livewire::test(EstadoDeCuenta::class)
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->count() === 10 && $timeline->total() === 26)
            ->call('nextPage')
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->currentPage() === 2 && $timeline->count() === 10)
            ->call('nextPage')
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->currentPage() === 3 && $timeline->count() === 6)
            ->set('movementsPerPage', 25)
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->currentPage() === 1 && $timeline->count() === 25)
            ->call('nextPage')
            ->set('movementType', 'payment')
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->currentPage() === 1 && $timeline->total() === 0)
            ->set('movementType', 'all')
            ->call('nextPage')
            ->call('setQuickFilter', 'this_month')
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->currentPage() === 1 && $timeline->total() === 26)
            ->call('nextPage')
            ->set('desde', today()->toDateString())
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->currentPage() === 1)
            ->set('movementsPerPage', 0)
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->perPage() === 10);
    }

    public function test_cancelled_and_consolidation_charges_are_neutral_in_the_movement_table(): void
    {
        [$user, $owner] = $this->createOwner();
        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'status' => ChargeStatus::Cancelled,
        ]);
        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'charge_type' => 'balance_consolidation',
        ]);
        $this->actingAs($user);

        Livewire::test(EstadoDeCuenta::class)
            ->assertViewHas('timeline', fn ($timeline): bool => $timeline->count() === 2)
            ->assertSee('Sin efecto (anulado o traspaso)')
            ->assertDontSeeHtml('os-charge-amount">+ ');
    }

    /**
     * @return array{0: User, 1: Propietario}
     */
    private function createOwner(): array
    {
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $owner = Propietario::factory()->create(['user_id' => $user->id]);

        return [$user, $owner];
    }

    private function invokeProtectedMethod(object $object, string $method, array $args = []): mixed
    {
        $reflection = new \ReflectionMethod($object, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($object, $args);
    }
}
