<?php

namespace Tests\Feature;

use App\Domain\Documents\Services\DocumentAuthorizationService;
use App\Domain\Documents\Services\DocumentService;
use App\Domain\Owners\Services\CommunitySettingsService;
use App\Domain\Owners\Services\ShareContributionService;
use App\Domain\Owners\Services\ShareHoldingService;
use App\Filament\Admin\Resources\Documents\Pages\ManageDocuments;
use App\Filament\Admin\Resources\ShareContributionResource;
use App\Filament\Admin\Resources\ShareHoldingResource;
use App\Filament\Admin\Resources\ShareHoldingResource\Pages\ManageShareHoldings;
use App\Filament\Admin\Resources\ShareHoldingResource\Pages\ViewParticipation;
use App\Filament\Admin\Widgets\ParticipationContributionsTable;
use App\Filament\Admin\Widgets\ParticipationHoldingsTable;
use App\Filament\Admin\Widgets\ParticipationMovementsTable;
use App\Livewire\DocumentManager;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Propietario;
use App\Models\ShareContribution;
use App\Models\ShareHolding;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ParticipationFilamentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        app(CommunitySettingsService::class)->update([
            'mode' => 'shares', 'square_meters_per_share' => '800', 'share_precision' => 4, 'authorized_shares' => null,
        ], 'Prueba participaciones', $admin);
    }

    public function test_summary_consolidates_active_acquisitions_and_distinguishes_unknown_from_zero(): void
    {
        $known = Propietario::factory()->create(['nombre' => 'Ana']);
        $unknown = Propietario::factory()->create(['nombre' => 'Bruno']);
        $new = Propietario::factory()->create(['nombre' => 'Carlos']);
        $service = app(ShareContributionService::class);
        $service->recordOpening($known, '10', '0', null, null, 'opening-zero', auth()->user());
        $acquisition = $service->acquire($known, '2', '500', today()->toDateString(), null, 'acquire', auth()->user());
        app(ShareHoldingService::class)->adjust($acquisition->holding, '2', 'inactive', 'inactive', 'Inactivación', auth()->user());
        app(ShareHoldingService::class)->initializeHistorical($unknown, '5', null, 'unknown', 'Sin importe', auth()->user());

        $page = Livewire::test(ManageShareHoldings::class)->assertCanSeeTableRecords([$known, $unknown, $new])
            ->assertTableColumnStateSet('active_quantity', 10, $known)
            ->assertTableColumnStateSet('active_area', 8000, $known)
            ->assertTableColumnStateSet('contribution_total', 500, $known)
            ->assertTableColumnStateSet('contribution_total', null, $unknown)
            ->filterTable('informacion', 'desconocida')->assertCanSeeTableRecords([$unknown, $new])->assertCanNotSeeTableRecords([$known]);
        $page->resetTableFilters()->filterTable('informacion', 'completa')->assertCanSeeTableRecords([$known])->assertCanNotSeeTableRecords([$unknown, $new]);
        $page->resetTableFilters()->searchTable($known->rut)->assertCanSeeTableRecords([$known])->assertCanNotSeeTableRecords([$unknown]);
        $this->assertTrue(ShareHoldingResource::shouldRegisterNavigation());
        $this->assertFalse(ShareContributionResource::shouldRegisterNavigation());
        $this->assertSame('Participaciones', ShareHoldingResource::getNavigationLabel());
        $this->assertNull(\App\Filament\Owner\Resources\ShareHoldingResource::getNavigationGroup());
        $this->assertSame('share-holdings', \App\Filament\Owner\Resources\ShareHoldingResource::getSlug());
    }

    public function test_individual_page_embeds_scoped_histories_and_document_manager(): void
    {
        $owner = Propietario::factory()->create();
        $other = Propietario::factory()->create();
        $service = app(ShareContributionService::class);
        $own = $service->recordOpening($owner, '10', '200', null, 'Historial propio', 'own', auth()->user());
        $foreign = $service->recordOpening($other, '20', '999', null, 'Historial ajeno', 'foreign', auth()->user());
        $page = Livewire::test(ViewParticipation::class, ['owner' => $owner->id])->assertOk()
            ->assertSee($owner->nombre_completo)->assertSee('Historial propio')->assertDontSee('Historial ajeno')
            ->assertSeeInOrder(['id="participacion-actual"', 'id="historial-cambios"', 'id="historial-aportes"', 'Documentos y comprobantes'], false)
            ->assertActionExists('adjust')->assertActionExists('transfer')
            ->assertActionExists('acquire')->assertActionExists('opening')
            ->assertDontSeeLivewire(ParticipationHoldingsTable::class)
            ->assertDontSeeLivewire(ParticipationContributionsTable::class)
            ->assertDontSeeLivewire(ParticipationMovementsTable::class)
            ->assertSee('<dt>Registrado por</dt><dd>'.e(auth()->user()->name).'</dd>', false)
            ->call('selectHistory', 'payments')->assertSet('selectedOperation', 'contribution:'.$own->id)
            ->mountAction('attachDocuments')->assertSeeLivewire(DocumentManager::class)
            ->assertSet('mountedActions.0.data.target', 'owner');
        Livewire::test(ParticipationContributionsTable::class, ['ownerId' => $owner->id])
            ->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$foreign]);
        Livewire::test(ParticipationHoldingsTable::class, ['ownerId' => $owner->id])
            ->assertCanSeeTableRecords($owner->shareHoldings)->assertCanNotSeeTableRecords($other->shareHoldings);
        $this->get(ShareHoldingResource::getUrl('view', ['owner' => $owner->id]))->assertOk();
    }

    public function test_selection_correction_and_registration_refresh_the_same_page_without_affecting_finance(): void
    {
        $owner = Propietario::factory()->create();
        $other = Propietario::factory()->create();
        $original = app(ShareContributionService::class)->recordOpening($owner, '2', '1000.25', '2025-01-02', 'Inicial', 'initial', auth()->user());
        $page = Livewire::test(ViewParticipation::class, ['owner' => $owner->id])
            ->assertSee('02/01/2025')->assertSee('$1.000,25')
            ->call('selectOperation', 'contribution:'.$original->id)
            ->assertSet('historyTab', 'payments')
            ->callAction('correct', data: ['corrected_amount' => '1.200,75', 'reason' => 'Corrección auditada', 'operation_key' => 'correct-page'])
            ->assertHasNoActionErrors()->assertSee('$1.200,75')->assertSee('Corrección auditada');
        $correction = ShareContribution::query()->where('type', 'correction')->sole();
        $this->assertSame('200.50', $correction->amount);
        $this->assertSame('1000.25', $original->fresh()->amount);
        $page->call('selectOperation', 'contribution:'.$correction->id)->assertActionHidden('correct')
            ->callAction('acquire', data: [
                'propietario_id' => $other->id, 'quantity' => '1.0001', 'amount' => '0',
                'acquired_at' => today()->toDateString(), 'operation_key' => 'refresh-acquisition',
            ])->assertHasNoActionErrors()->assertSee('3,0001')->assertSee('$1.200,75');
        $this->assertDatabaseHas('share_contributions', ['operation_key' => 'refresh-acquisition', 'propietario_id' => $owner->id, 'amount' => 0]);
        $this->assertDatabaseCount('collections', 0);
        $this->assertDatabaseCount('partner_charges', 0);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_adjust_and_transfer_use_scoped_acquisitions_and_refresh_totals(): void
    {
        $owner = Propietario::factory()->create();
        $target = Propietario::factory()->create();
        $holding = app(ShareHoldingService::class)->initializeHistorical($owner, '5', null, 'origin', 'Apertura', auth()->user());
        $page = Livewire::test(ViewParticipation::class, ['owner' => $owner->id])
            ->callAction('adjust', data: ['holding_id' => $holding->id, 'quantity' => '6', 'status' => 'active', 'reason' => 'Conciliado', 'operation_key' => 'adjust-page'])
            ->assertHasNoActionErrors()->assertSee('Conciliado')->assertSee('4.800 m²')
            ->callAction('transfer', data: ['holding_id' => $holding->id, 'recipient_id' => $target->id, 'quantity' => '2', 'reason' => 'Cesión', 'operation_key' => 'transfer-page'])
            ->assertHasNoActionErrors()->assertSee('Transferencia enviada')->assertSee('3.200 m²');
        $this->assertSame('4.0000', $holding->fresh()->quantity);
        $this->assertSame('2.0000', $target->shareHoldings()->sole()->quantity);
        $this->assertDatabaseCount('share_contributions', 0);
    }

    public function test_documents_are_shared_between_operation_and_consolidated_views_with_filters_and_auto_preview(): void
    {
        Storage::fake('documents');
        $owner = Propietario::factory()->create();
        $other = Propietario::factory()->create();
        $contribution = app(ShareContributionService::class)->recordOpening($owner, '2', '0', null, 'Inicial', 'docs-opening', auth()->user());
        $type = DocumentType::create(['name' => 'Escritura', 'default_visibility' => 'owner']);
        $type->modules()->create(['module_key' => 'acciones']);
        $service = app(DocumentService::class);
        $general = $service->upload(auth()->user(), $owner, $type, UploadedFile::fake()->createWithContent('escritura.pdf', "%PDF-1.4\nfile"));
        $operationDocument = $service->upload(auth()->user(), $contribution, $type, UploadedFile::fake()->createWithContent('aporte.pdf', "%PDF-1.4\nfile"));
        $foreign = $service->upload(auth()->user(), $other, $type, UploadedFile::fake()->createWithContent('ajeno.pdf', "%PDF-1.4\nfile"));
        $page = Livewire::test(ViewParticipation::class, ['owner' => $owner->id])
            ->assertSee('escritura.pdf')->assertSee('aporte.pdf')->assertDontSee('ajeno.pdf')
            ->call('selectOperation', 'contribution:'.$contribution->id)
            ->assertSet('selectedDocument', $operationDocument->id)
            ->assertSee(route('documents.file', [$operationDocument, 'preview']), false)
            ->set('documentOrigin', 'operations')
            ->assertDontSee('escritura.pdf')->assertSee('aporte.pdf')
            ->set('documentType', '999999')->assertSee('No hay documentos en esta categoría.')
            ->mountAction('previewDocument', arguments: ['document' => $operationDocument->id])
            ->assertSee('Vista previa de aporte.pdf');
        $page->unmountAction()->mountAction('attachDocuments', arguments: ['target' => 'contribution:'.$contribution->id])
            ->assertSeeLivewire(DocumentManager::class);
        $this->assertDatabaseCount('documents', 3);

        Role::findOrCreate('propietario', 'web');
        $owner->user->assignRole('propietario');
        $other->user->assignRole('propietario');
        $this->assertTrue(app(DocumentAuthorizationService::class)->canView($owner->user, $operationDocument));
        $this->assertFalse(app(DocumentAuthorizationService::class)->canView($other->user, $operationDocument));
        $this->actingAs($other->user)->get(route('documents.file', [$operationDocument, 'preview']))->assertForbidden();
    }

    public function test_upload_refreshes_the_selected_operation_and_reuses_the_document_in_the_center(): void
    {
        Storage::fake('documents');
        $owner = Propietario::factory()->create();
        $original = app(ShareContributionService::class)->recordOpening($owner, '1', '500', null, null, 'upload-origin', auth()->user());
        $correction = app(ShareContributionService::class)->correct($original, '600', 'Corrección con respaldo', 'upload-correction', auth()->user());
        $type = DocumentType::create(['name' => 'Certificado', 'default_visibility' => 'owner']);
        $type->modules()->create(['module_key' => 'acciones']);
        $page = Livewire::test(ViewParticipation::class, ['owner' => $owner->id])
            ->call('selectOperation', 'contribution:'.$correction->id)->assertSee('No hay documentos asociados.');
        Livewire::test(DocumentManager::class, ['entity' => $correction, 'moduleKey' => 'acciones'])
            ->set('typeId', $type->id)->set('files', [UploadedFile::fake()->createWithContent('respaldo-correccion.pdf', "%PDF-1.4\nfile")])
            ->call('saveDocuments')->assertHasNoErrors()->assertDispatched('participation-documents-updated');
        $document = Document::query()->sole();
        $page->dispatch('participation-documents-updated')->assertSet('selectedOperation', 'contribution:'.$correction->id)
            ->assertSet('selectedDocument', $document->id)->assertSee('respaldo-correccion.pdf')
            ->call('selectHistory', 'changes')->assertSet('selectedDocument', null);
        Livewire::test(ManageDocuments::class)
            ->filterTable('owner', $owner->id)->filterTable('entity', ShareContribution::class)->assertCanSeeTableRecords([$document]);
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseCount('documentables', 1);
        $this->assertDatabaseCount('collections', 0);
        $this->assertDatabaseCount('expenses', 0);
        Role::findOrCreate('propietario', 'web');
        $owner->user->assignRole('propietario');
        $this->actingAs($owner->user);
        Filament::setCurrentPanel(Filament::getPanel('owner'));
        Livewire::test(\App\Filament\Owner\Resources\Documents\Pages\ManageDocuments::class)
            ->set('activeTab', 'shares')->assertCanSeeTableRecords([$document]);
    }

    public function test_unknown_and_explicit_zero_are_different_on_the_individual_page(): void
    {
        $unknown = Propietario::factory()->create();
        $zero = Propietario::factory()->create();
        app(ShareHoldingService::class)->initializeHistorical($unknown, '2.125', null, 'unknown-page', 'Sin importe', auth()->user());
        app(ShareContributionService::class)->recordOpening($zero, '1', '0', null, null, 'zero-page', auth()->user());
        Livewire::test(ViewParticipation::class, ['owner' => $unknown->id])->assertSee('No informado')->assertSee('Desconocida')
            ->assertSee('2,125')->assertDontSee('$0');
        Livewire::test(ViewParticipation::class, ['owner' => $zero->id])->assertSee('$0')->assertSee('Importes registrados');
    }

    public function test_existing_acquisitions_are_integrated_without_inventing_an_amount_for_each_holding(): void
    {
        $owner = Propietario::factory()->create();
        $holding = app(ShareHoldingService::class)->acquire($owner, '2', '2025-02-01', 'existing-holding', 'Adquisición existente', auth()->user());
        $legacy = ShareHolding::create(['propietario_id' => $owner->id, 'quantity' => '3', 'square_meters_per_share' => '500', 'acquired_at' => '2025-03-04', 'status' => 'active']);
        $opening = app(ShareContributionService::class)->recordOpening($owner, '5', '20000', null, 'Saldo consolidado', 'existing-opening', auth()->user());
        Livewire::test(ViewParticipation::class, ['owner' => $owner->id])->assertSee('04/03/2025')
            ->assertSee('Adquisición histórica sin movimiento')->assertDontSeeLivewire(ParticipationHoldingsTable::class)
            ->call('selectOperation', 'movement:'.$holding->movements()->sole()->id)->assertSee('Incluido en saldo histórico AP-'.$opening->id)
            ->call('selectOperation', 'contribution:'.$opening->id)->assertSee('Adquisiciones incluidas en el saldo histórico')->assertSee('Según desglose de adquisiciones')
            ->call('selectOperation', 'holding:'.$legacy->id)->assertSee('Adquisición histórica sin movimiento');
        $this->assertDatabaseCount('share_holdings', 2);
        $this->assertDatabaseCount('share_movements', 1);
        $this->assertDatabaseCount('share_contributions', 1);
    }

    public function test_cross_owner_operation_document_and_holding_access_is_rejected(): void
    {
        $owner = Propietario::factory()->create();
        $other = Propietario::factory()->create();
        $foreign = app(ShareContributionService::class)->acquire($other, '2', '10', today()->toDateString(), null, 'foreign-op', auth()->user());
        Livewire::test(ViewParticipation::class, ['owner' => $owner->id])->call('selectOperation', 'contribution:'.$foreign->id)->assertNotFound();
        Livewire::test(ViewParticipation::class, ['owner' => $owner->id])->call('selectDocument', 999)->assertNotFound();
        Livewire::test(ViewParticipation::class, ['owner' => $owner->id])
            ->callAction('adjust', data: ['holding_id' => $foreign->share_holding_id, 'quantity' => '5', 'status' => 'active', 'reason' => 'No autorizado', 'operation_key' => 'forged-holding'])
            ->assertHasActionErrors(['holding_id']);
        $this->assertSame('2.0000', $foreign->holding->fresh()->quantity);
    }

    public function test_legacy_receipts_support_authorized_preview_and_download_without_copying_files(): void
    {
        Storage::fake('local');
        $owner = Propietario::factory()->create();
        $other = Propietario::factory()->create();
        $entry = app(ShareContributionService::class)->acquire($owner, '2', '500', today()->toDateString(), null, 'legacy-receipt', auth()->user(),
            UploadedFile::fake()->createWithContent('comprobante.pdf', "%PDF-1.4\nfile"));
        Livewire::test(ViewParticipation::class, ['owner' => $owner->id])->assertSee('Comprobante original del aporte')->assertSee('Comprobante original AP-'.$entry->id);
        $this->get(route('participations.receipt', [$entry, 'preview']))->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('participations.receipt', [$entry, 'download']))->assertOk()->assertDownload();
        Role::findOrCreate('propietario', 'web');
        $owner->user->assignRole('propietario');
        $other->user->assignRole('propietario');
        $this->actingAs($owner->user)->get(route('participations.receipt', [$entry, 'preview']))->assertOk();
        $this->actingAs($other->user)->get(route('participations.receipt', [$entry, 'preview']))->assertForbidden();
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_individual_acquisition_action_keeps_the_owner_preselected(): void
    {
        $owner = Propietario::factory()->create();
        Livewire::test(ViewParticipation::class, ['owner' => $owner->id])
            ->callAction('acquire', data: [
                'quantity' => '2', 'amount' => '500,25', 'acquired_at' => today()->toDateString(),
                'operation_key' => 'individual-acquisition',
            ])->assertHasNoActionErrors();

        $this->assertDatabaseHas('share_contributions', [
            'propietario_id' => $owner->id, 'amount' => 500.25,
        ]);
        Livewire::test(ViewParticipation::class, ['owner' => $owner->id])
            ->callAction('acquire', data: [
                'quantity' => '1', 'amount' => '500,251', 'acquired_at' => today()->toDateString(),
                'operation_key' => 'invalid-fraction',
            ])->assertHasActionErrors(['amount']);
        $this->assertDatabaseCount('share_contributions', 1);
    }

    public function test_unknown_historical_amount_does_not_create_zero_contribution(): void
    {
        $owner = Propietario::factory()->create();
        Livewire::test(ManageShareHoldings::class)->callTableAction('opening', data: [
            'propietario_id' => $owner->id, 'quantity' => '5', 'unknown_amount' => true,
            'operation_key' => 'unknown-history',
        ])->assertHasNoTableActionErrors();
        $this->assertDatabaseCount('share_contributions', 0);
        $this->assertSame('5.0000', ShareHolding::query()->sole()->quantity);
    }

    public function test_owner_cannot_access_individual_page_or_scoped_tables(): void
    {
        $owner = Propietario::factory()->create();
        Role::findOrCreate('propietario', 'web');
        $owner->user->assignRole('propietario');
        $this->actingAs($owner->user);
        Livewire::test(ViewParticipation::class, ['owner' => $owner->id])->assertForbidden();
        Livewire::test(ParticipationHoldingsTable::class, ['ownerId' => $owner->id])->assertForbidden();
        Livewire::test(ParticipationContributionsTable::class, ['ownerId' => $owner->id])->assertForbidden();
        Livewire::test(ParticipationMovementsTable::class, ['ownerId' => $owner->id])->assertForbidden();

    }
}
