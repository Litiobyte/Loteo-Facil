<?php

namespace Tests\Feature;

use App\Domain\Documents\Services\DocumentService;
use App\Filament\Admin\Resources\Documents\Pages\ManageDocuments;
use App\Filament\Owner\Resources\Collections\MyCollectionsResource;
use App\Filament\Owner\Resources\Documents\Pages\ManageDocuments as OwnerDocuments;
use App\Livewire\DocumentManager;
use App\Models\Collection;
use App\Models\CommunitySetting;
use App\Models\Document;
use App\Models\Documentable;
use App\Models\DocumentType;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DocumentCenterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
    }

    public function test_admin_and_owner_preview_files_inside_a_modal(): void
    {
        Storage::fake('documents');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('propietario', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $owner = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $type = DocumentType::create(['name' => 'Acta', 'default_visibility' => 'community']);
        $type->modules()->create(['module_key' => 'comunidad']);
        $pdf = app(DocumentService::class)->upload(
            $admin, CommunitySetting::current(), $type, UploadedFile::fake()->createWithContent('acta.pdf', "%PDF-1.4\nfile"),
        );
        $image = app(DocumentService::class)->upload(
            $admin, CommunitySetting::current(), $type, UploadedFile::fake()->image('plano.png'),
        );

        foreach (['admin' => [$admin, ManageDocuments::class], 'owner' => [$owner->user, OwnerDocuments::class]] as $panel => [$user, $pageClass]) {
            $this->actingAs($user);
            Filament::setCurrentPanel(Filament::getPanel($panel));
            foreach ([$pdf, $image] as $document) {
                $page = Livewire::test($pageClass)->mountTableAction('preview', $document);
                $action = $page->instance()->getMountedAction();
                $this->assertNotNull($action);
                $this->assertNull($action->getUrl());
                $this->assertSame('Vista previa del documento', $action->getModalHeading());
                $this->assertNull($action->getModalSubmitAction());
                $html = $action->getModalContent()->render();
                $this->assertStringContainsString($document->mime_type === 'application/pdf' ? '<iframe' : '<img', $html);
                $this->assertStringContainsString(route('documents.file', [$document, 'preview']), $html);
                $this->assertStringContainsString(route('documents.file', [$document, 'download']), $html);
            }
        }
    }

    public function test_admin_upload_modal_uses_spanish_labels_and_native_multiple_upload(): void
    {
        Role::findOrCreate('admin', 'web');
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = Livewire::test(ManageDocuments::class)
            ->assertSee('Subir nuevos archivos')
            ->mountAction('community')
            ->assertSeeLivewire(DocumentManager::class);
        $this->assertSame('Subir nuevos archivos', $page->instance()->getMountedAction()->getModalHeading());
        $manager = Livewire::test(DocumentManager::class, [
            'entity' => CommunitySetting::current(), 'moduleKey' => 'comunidad', 'embedded' => true,
        ])->assertSee('data-embedded-documents', false)
            ->assertSee('Máximo 10 MB por archivo')
            ->assertSee('Hasta 20 archivos por carga.');
        $upload = $manager->instance()->form->getComponents()[0];
        $this->assertInstanceOf(FileUpload::class, $upload);
        $this->assertTrue($upload->isMultiple());
    }

    public function test_php_rejected_upload_has_an_explanatory_spanish_message(): void
    {
        $file = UploadedFile::fake()->createWithContent('grande.pdf', "%PDF-1.4\nfile");
        $rejected = new UploadedFile($file->getPathname(), 'grande.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);
        $validator = Validator::make(['archivo' => $rejected], ['archivo' => ['file']]);
        $message = $validator->errors()->first('archivo');

        $this->assertStringContainsString('No se pudo recibir', $message);
        $this->assertStringContainsString('límite de carga del servidor', $message);
        $this->assertStringNotContainsString('validation.uploaded', $message);
    }

    public function test_partial_upload_names_failed_file_and_retry_does_not_duplicate_saved_files(): void
    {
        Storage::fake('documents');
        Role::findOrCreate('admin', 'web');
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $type = DocumentType::create(['name' => 'Acta', 'settings' => ['max_files' => 1]]);
        $type->modules()->create(['module_key' => 'comunidad']);
        $manager = Livewire::test(DocumentManager::class, [
            'entity' => CommunitySetting::current(), 'moduleKey' => 'comunidad', 'embedded' => true,
        ])->set('incomingFiles', [
            UploadedFile::fake()->createWithContent('primero.pdf', "%PDF-1.4\nfile"),
            UploadedFile::fake()->createWithContent('pendiente.pdf', "%PDF-1.4\nfile"),
        ])->set('fileTypes', [$type->id, $type->id])
            ->call('saveDocuments')->assertHasErrors('file')
            ->assertSee('pendiente.pdf: Se alcanzó el máximo de archivos para este tipo.')
            ->assertNotified('Carga incompleta')
            ->assertDispatched('participation-documents-updated');
        $this->assertDatabaseCount('documents', 1);
        $this->assertCount(1, $manager->get('files'));
        $type->update(['settings' => ['max_files' => 2]]);
        $manager->call('saveDocuments')->assertHasNoErrors()->assertSet('files', [])
            ->assertNotified('Documentos guardados');
        $this->assertDatabaseCount('documents', 2);
        $this->assertSame(1, Document::where('original_name', 'primero.pdf')->count());
    }

    public function test_storage_failure_is_visible_and_keeps_file_for_retry(): void
    {
        Role::findOrCreate('admin', 'web');
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $type = DocumentType::create(['name' => 'Acta']);
        $type->modules()->create(['module_key' => 'comunidad']);
        $this->mock(DocumentService::class)->shouldReceive('upload')->once()
            ->andThrow(new \RuntimeException('Detalle interno del almacenamiento'));

        $manager = Livewire::test(DocumentManager::class, [
            'entity' => CommunitySetting::current(), 'moduleKey' => 'comunidad', 'embedded' => true,
        ])->set('incomingFiles', [UploadedFile::fake()->createWithContent('acta.pdf', "%PDF-1.4\nfile")])
            ->set('fileTypes', [$type->id])->call('saveDocuments')
            ->assertHasErrors('files.0')
            ->assertSee('acta.pdf: No se pudo guardar el archivo.')
            ->assertDontSee('Detalle interno del almacenamiento')
            ->assertNotified('Carga incompleta');
        $this->assertCount(1, $manager->get('files'));
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_admin_can_stage_multiple_community_files_and_save_with_individual_types(): void
    {
        Storage::fake('documents');
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin);
        $community = CommunitySetting::current();
        $firstType = DocumentType::create(['name' => 'Acta', 'default_visibility' => 'community']);
        $secondType = DocumentType::create(['name' => 'Reglamento', 'default_visibility' => 'admin']);
        foreach ([$firstType, $secondType] as $type) {
            $type->modules()->create(['module_key' => 'comunidad']);
        }

        $manager = Livewire::test(DocumentManager::class, [
            'entity' => $community, 'moduleKey' => 'comunidad', 'embedded' => true,
        ])->set('incomingFiles', [
            UploadedFile::fake()->createWithContent('acta.pdf', "%PDF-1.4\nfile"),
            UploadedFile::fake()->image('reglamento.png'),
        ])->assertSet('incomingFiles', [])
            ->assertSee('acta.pdf')->assertSee('reglamento.png')->assertSee('Subir archivos');
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$manager->html());
        $xpath = new \DOMXPath($dom);
        $button = $xpath->query('//button[normalize-space(.)="Subir archivos"]')->item(0);
        $this->assertNotNull($button);
        $saveAction = $button->getAttribute('wire:click');
        $this->assertSame('saveDocuments', $saveAction);
        $this->assertSame('saveDocuments,files,incomingFiles', $button->getAttribute('wire:target'));
        $this->assertDatabaseCount('documents', 0);
        $manager->call($saveAction)->assertHasErrors(['fileTypes.0', 'fileTypes.1']);
        $this->assertDatabaseCount('documents', 0);
        $manager->set('fileTypes', [$firstType->id, $secondType->id])
            ->call($saveAction)->assertHasNoErrors()->assertSet('files', [])
            ->assertDispatched('participation-documents-updated');
        $this->assertDatabaseCount('documents', 2);
        foreach (['acta.pdf' => $firstType, 'reglamento.png' => $secondType] as $name => $type) {
            $document = Document::where('original_name', $name)->sole();
            $this->assertSame($type->id, $document->document_type_id);
            $this->assertSame($type->default_visibility, $document->visibility);
            $this->assertSame($admin->id, $document->uploaded_by);
            Storage::disk('documents')->assertExists($document->file_path);
            $this->assertDatabaseHas('documentables', [
                'document_id' => $document->id,
                'documentable_type' => $community->getMorphClass(),
                'documentable_id' => $community->id,
            ]);
        }
    }

    public function test_community_upload_rejects_types_from_other_modules(): void
    {
        Storage::fake('documents');
        Role::findOrCreate('admin', 'web');
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $type = DocumentType::create(['name' => 'Factura']);
        $type->modules()->create(['module_key' => 'finanzas']);
        Livewire::test(DocumentManager::class, [
            'entity' => CommunitySetting::current(), 'moduleKey' => 'comunidad', 'embedded' => true,
        ])->set('incomingFiles', [UploadedFile::fake()->createWithContent('factura.pdf', "%PDF-1.4\nfile")])
            ->set('fileTypes', [$type->id])
            ->call('saveDocuments')->assertHasErrors('type');
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('documents')->allFiles());
    }

    public function test_admin_center_filters_visible_documents_by_module_and_visibility(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $firstType = DocumentType::create(['name' => 'Contrato']);
        $firstType->modules()->create(['module_key' => 'acciones']);
        $secondType = DocumentType::create(['name' => 'Factura']);
        $secondType->modules()->create(['module_key' => 'finanzas']);
        $attributes = ['original_name' => 'a.pdf', 'stored_name' => 'a.pdf', 'disk' => 'documents', 'file_path' => 'a.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10, 'uploaded_by' => $admin->id];
        $first = Document::create($attributes + ['document_type_id' => $firstType->id, 'visibility' => 'admin']);
        $second = Document::create($attributes + ['document_type_id' => $secondType->id, 'visibility' => 'owner']);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ManageDocuments::class)->assertOk()
            ->assertCanSeeTableRecords([$first, $second])
            ->filterTable('module', 'acciones')
            ->assertCanSeeTableRecords([$first])->assertCanNotSeeTableRecords([$second]);
        Livewire::test(ManageDocuments::class)
            ->filterTable('visibility', 'owner')
            ->assertCanSeeTableRecords([$second])->assertCanNotSeeTableRecords([$first]);
        Livewire::test(ManageDocuments::class)
            ->callTableAction('edit', $first, ['description' => 'Editado'])
            ->assertHasNoTableActionErrors()
            ->mountAction('community')->assertSeeLivewire(DocumentManager::class);
        $this->assertSame('Editado', $first->fresh()->description);
    }

    public function test_owner_center_paginates_authorized_records_and_excludes_other_owners(): void
    {
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('propietario', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $owner = Propietario::factory()->create();
        $other = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $type = DocumentType::create(['name' => 'Contrato']);
        $attributes = ['document_type_id' => $type->id, 'original_name' => 'a.pdf', 'stored_name' => 'a.pdf', 'disk' => 'documents', 'file_path' => 'a.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10, 'uploaded_by' => $admin->id];
        $mine = Document::create($attributes + ['visibility' => 'owner']);
        $theirs = Document::create($attributes + ['visibility' => 'owner']);
        $mixed = Document::create($attributes + ['visibility' => 'owner']);
        $community = Document::create($attributes + ['visibility' => 'community']);
        Documentable::create(['document_id' => $mine->id, 'documentable_type' => Propietario::class, 'documentable_id' => $owner->id]);
        Documentable::create(['document_id' => $theirs->id, 'documentable_type' => Propietario::class, 'documentable_id' => $other->id]);
        Documentable::create(['document_id' => $mixed->id, 'documentable_type' => Propietario::class, 'documentable_id' => $owner->id]);
        Documentable::create(['document_id' => $mixed->id, 'documentable_type' => Propietario::class, 'documentable_id' => $other->id]);
        Documentable::create(['document_id' => $community->id, 'documentable_type' => CommunitySetting::class, 'documentable_id' => 1]);
        $this->actingAs($owner->user);
        Filament::setCurrentPanel(Filament::getPanel('owner'));
        Livewire::test(OwnerDocuments::class)
            ->assertOk()->assertSee('Mis acciones')->assertSee('Comprobantes financieros')
            ->assertCanSeeTableRecords([$mine, $community])->assertCanNotSeeTableRecords([$theirs, $mixed])
            ->set('activeTab', 'community')
            ->assertCanSeeTableRecords([$community])->assertCanNotSeeTableRecords([$mine]);
    }

    public function test_metadata_edit_ignores_client_supplied_security_and_storage_fields(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $other = User::factory()->create();
        $type = DocumentType::create(['name' => 'Privado']);
        $document = Document::create([
            'document_type_id' => $type->id, 'original_name' => 'a.pdf', 'stored_name' => 'a.pdf',
            'disk' => 'documents', 'file_path' => 'a.pdf', 'mime_type' => 'application/pdf',
            'file_size' => 10, 'uploaded_by' => $admin->id, 'visibility' => 'admin',
        ]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ManageDocuments::class)->callTableAction('edit', $document, [
            'description' => 'Correcto', 'visibility' => 'community', 'uploaded_by' => $other->id,
            'community_id' => 2, 'disk' => 'public', 'file_path' => '../secret',
        ])->assertHasNoTableActionErrors();
        $document->refresh();
        $this->assertSame('Correcto', $document->description);
        $this->assertSame('admin', $document->visibility);
        $this->assertSame($admin->id, $document->uploaded_by);
        $this->assertSame(1, $document->community_id);
        $this->assertSame('documents', $document->disk);
        $this->assertSame('a.pdf', $document->file_path);
    }

    public function test_admin_can_filter_by_owner_and_entity_with_compact_icon_actions(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $owner = Propietario::factory()->create();
        $other = Propietario::factory()->create();
        $payment = Collection::factory()->create(['propietario_id' => $owner->id]);
        $type = DocumentType::create(['name' => 'Recibo']);
        $attributes = ['document_type_id' => $type->id, 'original_name' => 'a.pdf', 'stored_name' => 'a.pdf', 'disk' => 'documents', 'file_path' => 'a.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10, 'uploaded_by' => $admin->id];
        $linked = Document::create($attributes);
        $unrelated = Document::create($attributes);
        Documentable::create(['document_id' => $linked->id, 'documentable_type' => Collection::class, 'documentable_id' => $payment->id]);
        Documentable::create(['document_id' => $unrelated->id, 'documentable_type' => Propietario::class, 'documentable_id' => $other->id]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ManageDocuments::class)
            ->filterTable('owner', $owner->id)
            ->assertCanSeeTableRecords([$linked])->assertCanNotSeeTableRecords([$unrelated])
            ->assertTableActionDoesNotExist('origin')
            ->assertTableActionDoesNotExist('view');
        Livewire::test(ManageDocuments::class)
            ->filterTable('entity', Collection::class)
            ->assertCanSeeTableRecords([$linked])->assertCanNotSeeTableRecords([$unrelated]);
    }

    public function test_admin_file_table_has_only_requested_columns_and_icon_actions_with_confirmed_delete(): void
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Storage::fake('documents');
        $type = DocumentType::create(['name' => 'Acta']);
        $type->modules()->create(['module_key' => 'comunidad']);
        $document = app(DocumentService::class)->upload(
            $admin, CommunitySetting::current(), $type, UploadedFile::fake()->createWithContent('acta.pdf', "%PDF-1.4\nfile"),
        );
        $longName = str_repeat('documento-comunitario-', 10).'.pdf';
        $document->update(['original_name' => $longName]);
        $page = Livewire::test(ManageDocuments::class);
        $table = $page->instance()->getTable();
        $page->assertSee($longName)
            ->assertSee('document-files-table')
            ->assertSee('document-name-cell')
            ->assertSee('document-type-cell')
            ->assertSee('document-name-text');
        $this->assertSame('100%', $table->getColumn('original_name')->getWidth());
        $this->assertSame($longName, $table->getColumn('original_name')->record($document)->getTooltip());
        $this->assertSame(['original_name', 'type.name', 'category.name', 'visibility', 'document_date'], array_keys($table->getColumns()));
        $actions = $table->getFlatRecordActions();
        $this->assertSame(['preview', 'download', 'edit', 'delete'], array_keys($actions));
        foreach ($actions as $action) {
            $this->assertTrue($action->isIconButton());
            $this->assertNotEmpty($action->getIcon());
            $this->assertNotEmpty($action->getTooltip());
        }
        $page->mountTableAction('delete', $document);
        $this->assertTrue($page->instance()->getMountedAction()->isConfirmationRequired());
        $this->assertNotSoftDeleted($document);
        $page->callMountedAction()->assertHasNoTableActionErrors();
        $this->assertSoftDeleted($document);
        Storage::disk('documents')->assertExists($document->file_path);
    }

    public function test_owner_center_paginates_in_database_and_links_to_own_payment(): void
    {
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('propietario', 'web');
        $admin = User::factory()->create()->assignRole('admin');
        $owner = Propietario::factory()->create();
        $owner->user->assignRole('propietario');
        $payment = Collection::factory()->create(['propietario_id' => $owner->id]);
        $type = DocumentType::create(['name' => 'Recibo']);
        $attributes = ['document_type_id' => $type->id, 'original_name' => 'a.pdf', 'stored_name' => 'a.pdf', 'disk' => 'documents', 'file_path' => 'a.pdf', 'mime_type' => 'application/pdf', 'file_size' => 10, 'uploaded_by' => $admin->id, 'visibility' => 'owner'];
        for ($index = 0; $index < 15; $index++) {
            $document = Document::create($attributes);
            Documentable::create(['document_id' => $document->id, 'documentable_type' => Collection::class, 'documentable_id' => $payment->id]);
        }
        $this->actingAs($owner->user);
        Filament::setCurrentPanel(Filament::getPanel('owner'));
        $component = Livewire::test(OwnerDocuments::class)->assertOk();
        $records = $component->instance()->getTableRecords();
        $this->assertCount(10, $records);
        $this->assertSame(15, $records->total());
        $component->assertTableActionHasUrl('origin', MyCollectionsResource::getUrl('view', ['record' => $payment], panel: 'owner'), $document);
    }
}
