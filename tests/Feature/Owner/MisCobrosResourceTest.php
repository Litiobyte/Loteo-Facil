<?php

namespace Tests\Feature\Owner;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Domain\Expenses\Enums\ExpenseDistributionType;
use App\Filament\Owner\Resources\Cobros\MisCobrosResource;
use App\Filament\Owner\Resources\Cobros\Pages\ListMisCobros;
use App\Filament\Owner\Resources\Cobros\Pages\ViewCobro;
use App\Livewire\DocumentManager;
use App\Models\Collection;
use App\Models\CollectionAllocation;
use App\Models\Document;
use App\Models\Documentable;
use App\Models\DocumentType;
use App\Models\PartnerCharge;
use App\Models\PartnerChargeConsolidationLink;
use App\Models\Propietario;
use App\Models\User;
use App\Support\OwnerChargePresentation;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MisCobrosResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('propietario', 'web');
        Filament::setCurrentPanel(Filament::getPanel('owner'));
    }

    public function test_redesigned_list_uses_real_scoped_totals_and_statuses(): void
    {
        [$user, $owner] = $this->createOwner();
        $pending = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 15000, 'paid_amount' => 5000, 'status' => ChargeStatus::Partial, 'description' => 'Mi cobro vencido', 'due_date' => today()->subDay()]);
        $consolidated = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 5000, 'status' => ChargeStatus::Consolidated, 'description' => 'Mi cobro consolidado']);
        $paid = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 2000, 'paid_amount' => 2000, 'status' => ChargeStatus::Paid]);
        PartnerCharge::factory()->create(['description' => 'Cobro privado ajeno', 'amount' => 999999]);
        $this->actingAs($user);

        $this->get(MisCobrosResource::getUrl())->assertOk()
            ->assertSee('Detalle de mis cobros')->assertSee(OwnerChargePresentation::concept($pending))
            ->assertSee('Emitido')->assertSee(OwnerChargePresentation::concept($consolidated))->assertDontSee('Aplicaciones')
            ->assertDontSee('Cobro privado ajeno');

        Livewire::test(ListMisCobros::class)
            ->assertViewHas('pendingBalance', 10000.0)
            ->assertViewHas('pendingCount', 1)
            ->assertViewHas('issuedTotal', fn ($value): bool => (float) $value === 22000.0)
            ->assertViewHas('paidTotal', fn ($value): bool => (float) $value === 0.0)
            ->assertViewHas('nonMonetaryTotal', 0)
            ->assertViewHas('chargeCount', 3)
            ->assertCanSeeTableRecords([$pending, $consolidated, $paid])
            ->set('activeTab', 'consolidated')
            ->assertCanSeeTableRecords([$consolidated])
            ->assertCanNotSeeTableRecords([$pending, $paid])
            ->set('activeTab', 'all')
            ->searchTable('Mi cobro vencido')
            ->assertCanSeeTableRecords([$pending])
            ->assertCanNotSeeTableRecords([$consolidated, $paid]);
    }

    public function test_badge_warns_about_positive_debt_of_current_owner_only(): void
    {
        [$user, $owner] = $this->createOwner();
        foreach ([
            [ChargeStatus::Pending, 0],
            [ChargeStatus::Partial, 500],
            [ChargeStatus::Pending, 1000],
            [ChargeStatus::Paid, 1000],
            [ChargeStatus::Cancelled, 0],
            [ChargeStatus::Consolidated, 0],
        ] as [$status, $paid]) {
            PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 1000, 'paid_amount' => $paid, 'status' => $status]);
        }
        PartnerCharge::factory()->create();
        $this->actingAs($user);
        $this->assertSame('Pendiente', MisCobrosResource::getNavigationBadge());
        $this->assertSame('danger', MisCobrosResource::getNavigationBadgeColor());
        [$otherUser] = $this->createOwner();
        $this->actingAs($otherUser);
        $this->assertNull(MisCobrosResource::getNavigationBadge());
    }

    public function test_empty_list_and_detail_access_remain_scoped(): void
    {
        [$user] = $this->createOwner();
        $other = PartnerCharge::factory()->create(['description' => 'Detalle privado']);
        $this->actingAs($user);
        Livewire::test(ListMisCobros::class)->assertViewHas('chargeCount', 0)
            ->assertViewHas('hasConsolidated', false)->assertSee('Sin cobros registrados')
            ->assertDontSee('Sobre tus cobros anteriores:')->assertDontSee('Detalle privado');
        $this->get(MisCobrosResource::getUrl('view', ['record' => $other]))->assertNotFound();
    }

    public function test_export_respects_owner_search_and_tab_and_neutralizes_formulas(): void
    {
        [$user, $owner] = $this->createOwner();
        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'charge_type' => 'opening_balance', 'expense_id' => null, 'description' => '=HYPERLINK("example")', 'status' => ChargeStatus::Partial, 'amount' => 15000, 'paid_amount' => 5000]);
        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'description' => 'Historial consolidado', 'status' => ChargeStatus::Consolidated]);
        PartnerCharge::factory()->create(['description' => 'Exportación privada ajena']);
        $this->actingAs($user);
        $page = Livewire::test(ListMisCobros::class)->searchTable('HYPERLINK');
        $csv = TestResponse::fromBaseResponse($page->instance()->exportCsv())->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('15000', $csv);
        $this->assertStringNotContainsString('Saldo pendiente', $csv);
        $this->assertStringNotContainsString('aplicado', $csv);
        $this->assertStringNotContainsString('Historial consolidado', $csv);
        $this->assertStringNotContainsString('Exportación privada ajena', $csv);
        $page->call('exportCsv')->assertFileDownloaded('mis-cobros.csv');
    }

    public function test_existing_detail_preserves_snapshot_and_payment_history(): void
    {
        [$user, $owner] = $this->createOwner();
        $charge = PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'calculation_type' => ExpenseDistributionType::ProportionalByShares,
            'distribution_snapshot' => ['unit' => 'shares', 'base' => '12', 'total_base' => '120', 'quantity' => '12'],
        ]);
        $this->actingAs($user);
        Livewire::test(ViewCobro::class, ['record' => $charge->getRouteKey()])
            ->assertSee('¿Cómo se calculó mi cobro?')->assertSee('Mis acciones al emitir')->assertSee('120')
            ->assertDontSee('Mi base congelada')->assertDontSee('shares')->assertDontSee('fi-breadcrumbs', false);
    }

    public function test_pending_balance_card_is_yellow_for_debt_and_green_for_zero(): void
    {
        [$user, $owner] = $this->createOwner();
        $this->actingAs($user);

        foreach ([
            [ChargeStatus::Pending, 0, 'cd-pending'],
            [ChargeStatus::Partial, 500, 'cd-pending'],
            [ChargeStatus::Paid, 1000, 'cd-highlight'],
            [ChargeStatus::Cancelled, 0, 'cd-highlight'],
            [ChargeStatus::Consolidated, 0, 'cd-highlight'],
        ] as [$status, $paid, $colorClass]) {
            $charge = PartnerCharge::factory()->create([
                'propietario_id' => $owner->id, 'amount' => 1000, 'paid_amount' => $paid, 'status' => $status,
            ]);
            Livewire::test(ViewCobro::class, ['record' => $charge->id])
                ->assertOk()->assertSee('cd-metric '.$colorClass, false)
                ->assertDontSee('cd-metric '.($colorClass === 'cd-pending' ? 'cd-highlight' : 'cd-pending'), false);
        }
    }

    public function test_detail_adapts_participation_without_reconstructing_missing_bases(): void
    {
        [$user, $owner] = $this->createOwner();
        $this->actingAs($user);

        foreach ([
            [ExpenseDistributionType::ProportionalByEquivalentArea, ['base' => '5000', 'total_base' => '20000'], 'Mi superficie equivalente al emitir', '0,5 ha'],
            [ExpenseDistributionType::ProportionalByHectares, [], 'Mis hectáreas al emitir', '2,5'],
            [ExpenseDistributionType::EqualByPartner, ['base' => '1', 'total_base' => '8'], 'Propietarios considerados', '8'],
            [ExpenseDistributionType::Manual, ['base' => '9000', 'total_base' => '10000'], 'Personalizada', 'El monto fue asignado de forma personalizada'],
        ] as [$type, $snapshot, $label, $value]) {
            $charge = PartnerCharge::factory()->create([
                'propietario_id' => $owner->id, 'calculation_type' => $type,
                'distribution_snapshot' => $snapshot,
                'partner_hectares_at_moment' => '2.5', 'total_hectares_at_moment' => '10',
            ]);
            Livewire::test(ViewCobro::class, ['record' => $charge->id])
                ->assertOk()->assertSee($label)->assertSee($value)
                ->assertDontSee('Unidad de distribución')->assertDontSee('Notas de cálculo');
        }

        $charge = PartnerCharge::factory()->create([
            'propietario_id' => $owner->id, 'calculation_type' => ExpenseDistributionType::ProportionalByShares,
            'distribution_snapshot' => null, 'percentage_applied' => null, 'due_date' => null,
        ]);
        Livewire::test(ViewCobro::class, ['record' => $charge->id])->assertOk()
            ->assertDontSee('Mis acciones al emitir')->assertDontSee('Total de acciones consideradas')
            ->assertDontSee('Vencimiento:')->assertDontSee('Mi proporción del gasto');
    }

    public function test_detail_shows_only_confirmed_non_cancelled_payments_and_stored_balance(): void
    {
        [$user, $owner] = $this->createOwner();
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 10000]);
        foreach ([
            ['confirmed', 'pending_application', 'Pago visible'],
            ['pending', 'pending_application', 'Pago no confirmado'],
            ['confirmed', 'cancelled', 'Pago cancelado'],
        ] as [$confirmation, $status, $reference]) {
            $payment = Collection::factory()->create([
                'propietario_id' => $owner->id, 'amount' => 1000, 'confirmation_status' => $confirmation,
                'status' => $status, 'reference' => $reference,
            ]);
            CollectionAllocation::factory()->create(['collection_id' => $payment->id, 'partner_charge_id' => $charge->id, 'amount' => 1000]);
        }
        $charge->update(['paid_amount' => 1000, 'status' => ChargeStatus::Partial]);
        $this->actingAs($user);
        Livewire::test(ViewCobro::class, ['record' => $charge->id])->assertOk()
            ->assertSee('Pago visible')->assertDontSee('Pago no confirmado')->assertDontSee('Pago cancelado')
            ->assertSee('9.000')->assertSee('1.000')->assertSee('Mis pagos aplicados');
        $this->assertSame('1000.00', $charge->fresh()->paid_amount);
    }

    public function test_consolidated_and_cancelled_details_do_not_present_transferred_balance_as_debt_or_payment(): void
    {
        [$user, $owner] = $this->createOwner();
        $source = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'amount' => 1500, 'status' => ChargeStatus::Consolidated]);
        $target = PartnerCharge::factory()->create([
            'propietario_id' => $owner->id, 'expense_id' => null, 'charge_type' => 'balance_consolidation',
            'amount' => 1500, 'consolidation_year' => 2026, 'consolidation_month' => 11,
        ]);
        PartnerChargeConsolidationLink::create(['source_charge_id' => $source->id, 'consolidated_charge_id' => $target->id, 'transferred_amount' => 1500]);
        $this->actingAs($user);
        Livewire::test(ViewCobro::class, ['record' => $source->id])->assertOk()
            ->assertSee('Este saldo se trasladó a otro cobro')->assertSee('No significa que haya sido pagado.');
        Livewire::test(ViewCobro::class, ['record' => $target->id])->assertOk()
            ->assertSee('Cobros que componen este saldo')->assertSee(OwnerChargePresentation::concept($source))
            ->assertDontSee('¿Cómo se calculó mi cobro?');
        $cancelled = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'status' => ChargeStatus::Cancelled]);
        Livewire::test(ViewCobro::class, ['record' => $cancelled->id])->assertOk()->assertSee('Este cobro está cancelado');
        $opening = PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'expense_id' => null, 'charge_type' => 'opening_balance']);
        Livewire::test(ViewCobro::class, ['record' => $opening->id])->assertOk()
            ->assertSee('saldo anterior registrado')->assertDontSee('¿Cómo se calculó mi cobro?');
    }

    public function test_detail_reuses_authorized_documents_and_protects_preview_and_download(): void
    {
        Storage::fake('documents');
        [$user, $owner] = $this->createOwner();
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id]);
        $type = DocumentType::create(['name' => 'Comprobante']);
        $documents = [];
        foreach (['owner', 'admin', 'expense'] as $visibility) {
            $path = 'communities/1/documents/'.Str::uuid().'.pdf';
            Storage::disk('documents')->put($path, '%PDF-1.4');
            $document = Document::create([
                'document_type_id' => $type->id, 'original_name' => "respaldo-{$visibility}.pdf",
                'stored_name' => basename($path), 'disk' => 'documents', 'file_path' => $path,
                'mime_type' => 'application/pdf', 'file_size' => 8, 'uploaded_by' => $user->id, 'visibility' => $visibility === 'expense' ? 'owner' : $visibility,
            ]);
            Documentable::create([
                'document_id' => $document->id,
                'documentable_type' => $visibility === 'expense' ? $charge->expense->getMorphClass() : PartnerCharge::class,
                'documentable_id' => $visibility === 'expense' ? $charge->expense_id : $charge->id,
            ]);
            $documents[$visibility] = $document;
        }
        $this->actingAs($user);
        Livewire::test(ViewCobro::class, ['record' => $charge->id])->assertOk()
            ->assertSeeLivewire(DocumentManager::class)->assertSee('respaldo-owner.pdf')->assertDontSee('respaldo-admin.pdf')->assertDontSee('respaldo-expense.pdf')
            ->assertSee('Vista previa')->assertSee('Descargar')->assertDontSee('Subir archivos');
        Livewire::test(DocumentManager::class, ['entity' => $charge, 'moduleKey' => 'finanzas', 'readOnly' => true])
            ->call('previewDocument', $documents['owner']->id)->assertSet('preview.name', 'respaldo-owner.pdf');
        foreach (['preview', 'download'] as $mode) {
            $this->get(route('documents.file', [$documents['owner'], $mode]))->assertOk();
            $this->get(route('documents.file', [$documents['admin'], $mode]))->assertForbidden();
            $this->get(route('documents.file', [$documents['expense'], $mode]))->assertForbidden();
        }
        [$otherUser] = $this->createOwner();
        $this->actingAs($otherUser);
        $this->get(route('documents.file', [$documents['owner'], 'download']))->assertForbidden();
    }

    public function test_scope_only_returns_authenticated_owner_charges(): void
    {
        [$user, $owner] = $this->createOwner();
        [, $otherOwner] = $this->createOwner();

        PartnerCharge::factory()->count(2)->create(['propietario_id' => $owner->id]);
        PartnerCharge::factory()->count(3)->create(['propietario_id' => $otherOwner->id]);

        $this->actingAs($user);

        $this->assertSame(2, MisCobrosResource::getEloquentQuery()->count());
    }

    public function test_scope_returns_empty_query_for_user_without_propietario(): void
    {
        $user = User::factory()->create();
        $user->assignRole('propietario');
        $this->actingAs($user);

        $this->assertSame(0, MisCobrosResource::getEloquentQuery()->count());
    }

    public function test_resource_is_read_only_for_owner(): void
    {
        [$user, $owner] = $this->createOwner();
        $charge = PartnerCharge::factory()->create(['propietario_id' => $owner->id]);

        $this->actingAs($user);

        $this->assertFalse(MisCobrosResource::canCreate());
        $this->assertFalse(MisCobrosResource::canEdit($charge));
        $this->assertFalse(MisCobrosResource::canDelete($charge));
    }

    public function test_can_view_only_own_charge(): void
    {
        [$user, $owner] = $this->createOwner();
        [, $otherOwner] = $this->createOwner();

        $ownCharge = PartnerCharge::factory()->create(['propietario_id' => $owner->id]);
        $otherCharge = PartnerCharge::factory()->create(['propietario_id' => $otherOwner->id]);

        $this->actingAs($user);

        $this->assertTrue(MisCobrosResource::canView($ownCharge));
        $this->assertFalse(MisCobrosResource::canView($otherCharge));
        $this->assertTrue(MisCobrosResource::getViewAuthorizationResponse($ownCharge)->allowed());
        $this->assertTrue(MisCobrosResource::getViewAuthorizationResponse($otherCharge)->denied());
        Livewire::test(ViewCobro::class, ['record' => $ownCharge->getRouteKey()])->assertOk();
        $this->get(MisCobrosResource::getUrl('view', ['record' => $otherCharge]))->assertNotFound();
    }

    public function test_status_label_translation_is_correct(): void
    {
        $this->assertSame('Emitido', MisCobrosResource::statusLabel(ChargeStatus::Pending));
        $this->assertSame('Emitido', MisCobrosResource::statusLabel(ChargeStatus::Partial));
        $this->assertSame('Saldado', MisCobrosResource::statusLabel(ChargeStatus::Paid));
        $this->assertSame('Cancelado', MisCobrosResource::statusLabel(ChargeStatus::Cancelled));
    }

    public function test_status_color_mapping_is_correct(): void
    {
        $this->assertSame('danger', MisCobrosResource::statusColor(ChargeStatus::Pending));
        $this->assertSame('warning', MisCobrosResource::statusColor(ChargeStatus::Partial));
        $this->assertSame('success', MisCobrosResource::statusColor(ChargeStatus::Paid));
        $this->assertSame('gray', MisCobrosResource::statusColor(ChargeStatus::Cancelled));
    }

    public function test_calculation_type_label_mapping_is_correct(): void
    {
        $this->assertSame('Partes iguales', MisCobrosResource::calculationTypeLabel(ExpenseDistributionType::EqualByPartner));
        $this->assertSame('Proporcional por hectáreas', MisCobrosResource::calculationTypeLabel(ExpenseDistributionType::ProportionalByHectares));
        $this->assertSame('Personalizada', MisCobrosResource::calculationTypeLabel(ExpenseDistributionType::Manual));
    }

    public function test_overdue_filter_condition_matches_overdue_unpaid_charges(): void
    {
        [$user, $owner] = $this->createOwner();

        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'status' => ChargeStatus::Pending->value,
            'due_date' => now()->subDay()->toDateString(),
        ]);
        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'status' => ChargeStatus::Paid->value,
            'due_date' => now()->subDay()->toDateString(),
        ]);

        $this->actingAs($user);

        $count = MisCobrosResource::getEloquentQuery()
            ->whereDate('due_date', '<', now()->toDateString())
            ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
            ->count();

        $this->assertSame(1, $count);
    }

    public function test_next_month_filter_condition_matches_next_month_charges_only(): void
    {
        [$user, $owner] = $this->createOwner();

        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'due_date' => now()->addMonthNoOverflow()->startOfMonth()->addDays(1)->toDateString(),
        ]);
        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'due_date' => now()->addMonthsNoOverflow(2)->startOfMonth()->toDateString(),
        ]);

        $this->actingAs($user);

        $count = MisCobrosResource::getEloquentQuery()
            ->whereBetween('due_date', [now()->addMonthNoOverflow()->startOfMonth()->toDateString(), now()->addMonthNoOverflow()->endOfMonth()->toDateString()])
            ->count();

        $this->assertSame(1, $count);
    }

    public function test_table_query_can_eager_load_expected_relationships(): void
    {
        [$user, $owner] = $this->createOwner();
        PartnerCharge::factory()->create(['propietario_id' => $owner->id]);

        $this->actingAs($user);

        $record = MisCobrosResource::getEloquentQuery()
            ->with(['expense.category', 'allocations.payment'])
            ->firstOrFail();

        $this->assertTrue($record->relationLoaded('expense'));
    }

    public function test_only_current_owner_records_are_returned_when_mixed_statuses_exist(): void
    {
        [$user, $owner] = $this->createOwner();
        [, $otherOwner] = $this->createOwner();

        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'status' => ChargeStatus::Pending->value]);
        PartnerCharge::factory()->create(['propietario_id' => $owner->id, 'status' => ChargeStatus::Paid->value]);
        PartnerCharge::factory()->create(['propietario_id' => $otherOwner->id, 'status' => ChargeStatus::Pending->value]);

        $this->actingAs($user);

        $this->assertSame(2, MisCobrosResource::getEloquentQuery()->count());
    }

    public function test_next_month_and_overdue_conditions_can_be_combined_safely(): void
    {
        [$user, $owner] = $this->createOwner();

        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'status' => ChargeStatus::Pending->value,
            'due_date' => now()->subDays(2)->toDateString(),
        ]);
        PartnerCharge::factory()->create([
            'propietario_id' => $owner->id,
            'status' => ChargeStatus::Partial->value,
            'due_date' => now()->addMonthNoOverflow()->startOfMonth()->addDays(4)->toDateString(),
        ]);

        $this->actingAs($user);

        $overdueCount = MisCobrosResource::getEloquentQuery()
            ->whereDate('due_date', '<', now()->toDateString())
            ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
            ->count();

        $nextMonthCount = MisCobrosResource::getEloquentQuery()
            ->whereBetween('due_date', [now()->addMonthNoOverflow()->startOfMonth()->toDateString(), now()->addMonthNoOverflow()->endOfMonth()->toDateString()])
            ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
            ->count();

        $this->assertSame(1, $overdueCount);
        $this->assertSame(1, $nextMonthCount);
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
}
