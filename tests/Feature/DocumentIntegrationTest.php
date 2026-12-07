<?php

namespace Tests\Feature;

use App\Domain\Documents\Services\DocumentService;
use App\Domain\Owners\Services\CommunitySettingsService;
use App\Filament\Admin\Resources\CollectionResource\Pages\ViewCollection;
use App\Filament\Admin\Resources\CommunitySettingResource\Pages\EditCommunitySettings;
use App\Filament\Admin\Resources\ExpenseFundingPayments\Pages\ViewExpenseFundingPayment;
use App\Filament\Admin\Resources\ExpenseResource\Pages\EditExpense;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ViewExpense;
use App\Filament\Admin\Resources\ShareHoldingResource\Pages\ManageShareHoldings;
use App\Filament\Admin\Widgets\ParticipationHoldingsTable;
use App\Filament\Owner\Pages\Dashboard;
use App\Filament\Owner\Resources\Collections\Pages\ViewCollection as OwnerViewCollection;
use App\Filament\Owner\Resources\Documents\Pages\ManageDocuments as OwnerManageDocuments;
use App\Filament\Resources\Lotes\Pages\ViewLote;
use App\Livewire\DocumentManager;
use App\Models\Collection;
use App\Models\CommunitySetting;
use App\Models\Document;
use App\Models\Documentable;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\ExpenseFundingPayment;
use App\Models\Lote;
use App\Models\Propietario;
use App\Models\ShareHolding;
use App\Models\ShareMovement;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DocumentIntegrationTest extends TestCase
{
    public function test_document_failure_does_not_disguise_successful_participation_acquisition(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        app(CommunitySettingsService::class)->update([
            'mode' => 'shares', 'square_meters_per_share' => '800', 'share_precision' => 4, 'authorized_shares' => null,
        ], 'Participaciones', $admin);
        $owner = Propietario::factory()->create();
        $type = DocumentType::create(['name' => 'Comprobante', 'default_visibility' => 'admin']);
        $type->modules()->create(['module_key' => 'acciones']);
        $this->mock(DocumentService::class)->shouldReceive('upload')->once()->andThrow(new \RuntimeException('Storage unavailable'));
        Livewire::test(ManageShareHoldings::class)->callTableAction('acquire', data: [
            'propietario_id' => $owner->id, 'quantity' => '2', 'amount' => '100',
            'acquired_at' => today()->toDateString(), 'operation_key' => 'document-failure',
            'receipt' => UploadedFile::fake()->createWithContent('comprobante.pdf', "%PDF-1.4\nfile"),
            'document_type_id' => $type->id,
        ])->assertHasNoTableActionErrors()->assertNotified('Operación registrada; comprobante pendiente');
        $this->assertDatabaseCount('share_contributions', 1);
        $this->assertDatabaseCount('share_holdings', 1);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_participation_acquisition_receipt_uses_document_module(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        app(CommunitySettingsService::class)->update([
            'mode' => 'shares', 'square_meters_per_share' => '800', 'share_precision' => 4, 'authorized_shares' => null,
        ], 'Participaciones', $admin);
        $owner = Propietario::factory()->create();
        $type = DocumentType::create(['name' => 'Comprobante', 'default_visibility' => 'admin']);
        $type->modules()->create(['module_key' => 'acciones']);
        Livewire::test(ManageShareHoldings::class)->callTableAction('acquire', data: [
            'propietario_id' => $owner->id, 'quantity' => '2', 'amount' => '100',
            'acquired_at' => today()->toDateString(), 'operation_key' => 'document-acquisition',
            'receipt' => UploadedFile::fake()->createWithContent('comprobante.pdf', "%PDF-1.4\nfile"),
            'document_type_id' => $type->id,
        ])->assertHasNoTableActionErrors();
        $document = Document::query()->sole();
        $movement = ShareMovement::query()->sole();
        $this->assertDatabaseHas('documentables', [
            'document_id' => $document->id, 'documentable_type' => $movement->getMorphClass(), 'documentable_id' => $movement->id,
        ]);
        Storage::disk('documents')->assertExists($document->file_path);
        $this->assertStringStartsWith('communities/1/documents/', $document->file_path);
        $this->assertDatabaseCount('collections', 0);
        $this->assertDatabaseCount('partner_charges', 0);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
        Storage::fake('documents');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('propietario', 'web');
    }

    public function test_financial_pages_embed_manager_and_upload_does_not_change_financial_status(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $expense = Expense::factory()->create();
        $payment = ExpenseFundingPayment::factory()->create(['expense_id' => $expense->id]);
        $collection = Collection::factory()->create();
        $type = DocumentType::create(['name' => 'Factura']);
        $type->modules()->create(['module_key' => 'finanzas']);
        $unrelated = Propietario::factory()->create();
        $unrelated->user->assignRole('propietario');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach ([[ViewExpense::class, $expense], [ViewExpenseFundingPayment::class, $payment], [ViewCollection::class, $collection]] as [$page, $record]) {
            Livewire::test($page, ['record' => $record->id])->assertOk()->assertSeeLivewire(DocumentManager::class);
            $before = $record->fresh()->getAttributes();
            Livewire::test(DocumentManager::class, ['entity' => $record, 'moduleKey' => 'finanzas'])
                ->set('typeId', $type->id)
                ->set('files', [UploadedFile::fake()->createWithContent('prueba.pdf', "%PDF-1.4\nfile")])
                ->call('saveDocuments')->assertHasNoErrors();
            $this->assertSame($before, $record->fresh()->getAttributes());
            $link = Documentable::where('documentable_type', $record->getMorphClass())->where('documentable_id', $record->id)->firstOrFail();
            $url = route('documents.file', [$link->document_id, 'download']);
            $this->actingAs($admin)->get($url)->assertOk();
            $this->actingAs($unrelated->user)->get($url)->assertForbidden();
            $this->actingAs($admin);
        }
    }

    public function test_expense_view_lists_documents_and_edit_provides_document_management(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $expense = Expense::factory()->create();
        $type = DocumentType::create(['name' => 'Factura']);
        $type->modules()->create(['module_key' => 'finanzas']);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ViewExpense::class, ['record' => $expense->id])
            ->assertOk()
            ->assertSee('Todavía no hay documentos adjuntos.')
            ->assertDontSee('Adjuntar archivos');

        $document = app(DocumentService::class)->upload(
            $admin, $expense, $type, UploadedFile::fake()->createWithContent('factura.pdf', "%PDF-1.4\nfile"),
        );

        Livewire::test(ViewExpense::class, ['record' => $expense->id])
            ->assertOk()
            ->assertSee('factura.pdf')
            ->assertSee('data-embedded-documents', false)
            ->assertSee('expense-document-row')
            ->assertSee(route('documents.file', [$document, 'download']), false)
            ->assertDontSee('Adjuntar archivos')
            ->assertDontSee('Archivo de reemplazo')
            ->assertDontSee('wire:click="remove(', false);

        Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->assertOk()
            ->assertSeeLivewire(DocumentManager::class)
            ->assertSee('factura.pdf')
            ->assertSee('Adjuntar archivos')
            ->assertSee('Archivo de reemplazo')
            ->assertSee('Eliminar');
    }

    public function test_collection_receipt_is_accessible_only_to_related_owner_and_administration(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $owner = Propietario::factory()->create();
        $other = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $other->user->assignRole('propietario');
        $collection = Collection::factory()->create(['propietario_id' => $owner->id]);
        $type = DocumentType::create(['name' => 'Comprobante', 'default_visibility' => 'owner']);
        $type->modules()->create(['module_key' => 'finanzas']);
        $document = app(DocumentService::class)->upload($admin, $collection, $type, UploadedFile::fake()->createWithContent('pago.pdf', "%PDF-1.4\nfile"));
        $url = route('documents.file', [$document, 'download']);
        $this->actingAs($admin)->get($url)->assertOk();
        $this->actingAs($owner->user)->get($url)->assertOk();
        Filament::setCurrentPanel(Filament::getPanel('owner'));
        Livewire::test(OwnerViewCollection::class, ['record' => $collection->id])->assertOk()->assertSeeLivewire(DocumentManager::class);
        $this->actingAs($other->user)->get($url)->assertForbidden();
    }

    public function test_community_documents_are_visible_to_owners_but_admin_only_documents_are_not(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $owner = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $community = CommunitySetting::current();
        $publicType = DocumentType::create(['name' => 'Reglamento', 'default_visibility' => 'community']);
        $publicType->modules()->create(['module_key' => 'comunidad']);
        $privateType = DocumentType::create(['name' => 'Interno', 'default_visibility' => 'admin']);
        $privateType->modules()->create(['module_key' => 'comunidad']);
        $service = app(DocumentService::class);
        $public = $service->upload($admin, $community, $publicType, UploadedFile::fake()->createWithContent('reglamento.pdf', "%PDF-1.4\nfile"));
        $private = $service->upload($admin, $community, $privateType, UploadedFile::fake()->createWithContent('interno.pdf', "%PDF-1.4\nfile"));
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(EditCommunitySettings::class)->assertOk()->assertSeeLivewire(DocumentManager::class);
        $this->actingAs($owner->user);
        Filament::setCurrentPanel(Filament::getPanel('owner'));
        Livewire::test(Dashboard::class)->assertOk()->assertDontSeeLivewire(DocumentManager::class);
        Livewire::test(OwnerManageDocuments::class)
            ->assertOk()
            ->set('activeTab', 'community')
            ->assertCanSeeTableRecords([$public])
            ->assertCanNotSeeTableRecords([$private])
            ->assertSee('reglamento.pdf')->assertDontSee('interno.pdf');
        Livewire::test(DocumentManager::class, ['entity' => $community, 'moduleKey' => 'comunidad'])
            ->assertSee('reglamento.pdf')->assertDontSee('interno.pdf');
        $this->get(route('documents.file', [$public, 'download']))->assertOk();
        $this->get(route('documents.file', [$private, 'download']))->assertForbidden();
    }

    public function test_share_movement_documents_belong_only_to_the_historic_source_holder(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $source = Propietario::factory()->create();
        $target = Propietario::factory()->create();
        $source->user->assignRole('propietario');
        $target->user->assignRole('propietario');
        $holding = ShareHolding::create(['propietario_id' => $source->id, 'quantity' => 1, 'square_meters_per_share' => 800, 'acquired_at' => today(), 'status' => 'active']);
        $targetHolding = ShareHolding::create(['propietario_id' => $target->id, 'quantity' => 1, 'square_meters_per_share' => 800, 'acquired_at' => today(), 'status' => 'active']);
        $movement = ShareMovement::create(['share_holding_id' => $holding->id, 'counterparty_holding_id' => $targetHolding->id, 'created_by' => $admin->id, 'operation_key' => 'doc-test', 'type' => 'transfer', 'quantity_before' => 2, 'quantity_after' => 1, 'context' => [], 'reason' => 'Transferencia']);
        $type = DocumentType::create(['name' => 'Contrato', 'default_visibility' => 'owner']);
        $type->modules()->create(['module_key' => 'acciones']);
        $document = app(DocumentService::class)->upload($admin, $movement, $type, UploadedFile::fake()->createWithContent('contrato.pdf', "%PDF-1.4\nfile"));
        $url = route('documents.file', [$document, 'download']);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ParticipationHoldingsTable::class, ['ownerId' => $source->id])->mountTableAction('history', $holding)->assertSeeLivewire(DocumentManager::class);
        $this->actingAs($source->user)->get($url)->assertOk();
        Livewire::test(DocumentManager::class, ['entity' => $movement, 'moduleKey' => 'acciones'])->assertSee('contrato.pdf');
        $this->actingAs($target->user)->get($url)->assertForbidden();
        Livewire::test(DocumentManager::class, ['entity' => $movement, 'moduleKey' => 'acciones'])->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk();
    }

    public function test_lot_detail_embeds_manager_for_admin(): void
    {
        $admin = User::factory()->create()->assignRole('admin');
        $owner = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $lot = Lote::factory()->create();
        $lot->propietarios()->attach($owner, ['status' => 'active', 'assigned_at' => now()]);
        $type = DocumentType::create(['name' => 'Plano']);
        $type->modules()->create(['module_key' => 'lotes']);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ViewLote::class, ['record' => $lot->id])->assertOk()->assertSeeLivewire(DocumentManager::class);
        Livewire::test(DocumentManager::class, ['entity' => $lot, 'moduleKey' => 'lotes'])
            ->set('typeId', $type->id)
            ->set('files', [UploadedFile::fake()->createWithContent('plano.pdf', "%PDF-1.4\nfile")])
            ->call('saveDocuments')->assertHasNoErrors();
        $document = Document::firstOrFail();
        $this->actingAs($owner->user)->get(route('documents.file', [$document, 'download']))->assertForbidden();
        Livewire::test(DocumentManager::class, ['entity' => $lot, 'moduleKey' => 'lotes'])->assertForbidden();
    }
}
