<?php

namespace Tests\Feature;

use App\Domain\Documents\Services\DocumentService;
use App\Filament\Admin\Resources\ExpenseResource;
use App\Filament\Admin\Resources\ExpenseResource\Pages\CreateExpense;
use App\Filament\Admin\Resources\ExpenseResource\Pages\EditExpense;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ViewExpense;
use App\Filament\Forms\ExpenseAttachments;
use App\Filament\Forms\FinancialReceipt;
use App\Livewire\DocumentManager;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpenseDocumentsUiTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
        Storage::fake('documents');
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('propietario', 'web');
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function type(string $name = 'Factura'): DocumentType
    {
        $type = DocumentType::create(['name' => $name, 'default_visibility' => 'admin']);
        $type->modules()->create(['module_key' => 'finanzas']);

        return $type;
    }

    private function pdf(string $name = 'factura.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\nfile");
    }

    private function expenseData(): array
    {
        return [
            'title' => 'Gasto con documentos',
            'expense_category_id' => ExpenseCategory::factory()->create()->id,
            'amount' => 1000,
            'expense_date' => today()->toDateString(),
            'distribution_type' => 'equal_by_partner',
        ];
    }

    public function test_view_shows_one_document_list_without_upload_controls(): void
    {
        $type = $this->type();

        foreach (['registered', 'distributed'] as $state) {
            $expense = Expense::factory()->{$state}()->create();
            $name = "respaldo-{$state}.pdf";
            app(DocumentService::class)->upload($this->admin, $expense, $type, $this->pdf($name));

            $page = Livewire::test(ViewExpense::class, ['record' => $expense->getRouteKey()])
                ->assertSeeLivewire(DocumentManager::class)
                ->assertSee($name)
                ->assertSee('data-embedded-documents', false)
                ->assertDontSee('Adjuntar archivos')
                ->assertDontSee('Guardar documentos')
                ->assertDontSee('Selecciona un tipo para cada archivo.')
                ->assertDontSee('wire:click="saveDocuments"', false)
                ->assertDontSee('Reemplazar')
                ->assertDontSee('Eliminar este documento del gasto')
                ->assertDontSee('Los nuevos archivos se adjuntan')
                ->assertDontSee('Las cargas y eliminaciones');

            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$page->html());
            $xpath = new \DOMXPath($dom);
            $this->assertSame(1, $xpath->query('//*[@*[name()="wire:snapshot" and contains(., \'document-manager\')]]')->length);
            $this->assertSame(0, $xpath->query('//input[@type="file"]')->length);
            $rows = $xpath->query('//*[@role="listitem" and contains(@class, "expense-document-row")]');
            $this->assertSame(1, $rows->length);
            $this->assertSame(2, $xpath->query('.//*[contains(@class, "expense-document-actions")]/*', $rows->item(0))->length);
        }
    }

    public function test_create_saves_multiple_files_with_individual_types_only_on_first_recurring_instance(): void
    {
        $invoice = $this->type();
        $contract = $this->type('Contrato');
        Livewire::test(CreateExpense::class)->fillForm($this->expenseData() + [
            'is_recurring' => true,
            'recurrence_end_date' => today()->addMonthsNoOverflow(2)->toDateString(),
            'attachments' => [
                ['file' => [$this->pdf('factura.pdf')], 'document_type_id' => $invoice->id],
                ['file' => [UploadedFile::fake()->image('respaldo.png')], 'document_type_id' => $contract->id],
            ],
        ])->call('create')->assertHasNoFormErrors();

        $head = Expense::query()->whereNull('parent_expense_id')->sole();
        $this->assertSame(3, Expense::count());
        $this->assertSame(2, Document::count());
        foreach (Document::all() as $document) {
            $this->assertDatabaseHas('documentables', [
                'document_id' => $document->id, 'documentable_type' => $head->getMorphClass(), 'documentable_id' => $head->id,
            ]);
            Storage::disk('documents')->assertExists($document->file_path);
            $this->assertSame('admin', $document->visibility);
        }
        $this->assertSame($invoice->id, Document::where('original_name', 'factura.pdf')->sole()->document_type_id);
        $this->assertSame($contract->id, Document::where('original_name', 'respaldo.png')->sole()->document_type_id);
    }

    public function test_create_native_multi_file_upload_populates_individual_compact_rows(): void
    {
        $type = $this->type();
        $page = Livewire::test(CreateExpense::class)->fillForm($this->expenseData());
        $this->assertInstanceOf(FileUpload::class, $page->instance()->form->getComponent('incomingAttachments'));
        $page->set('data.incomingAttachments', [$this->pdf('seleccion-uno.pdf'), $this->pdf('seleccion-dos.pdf')])
            ->assertSet('data.incomingAttachments', []);
        $rows = $page->get('data.attachments');
        $this->assertCount(2, $rows);
        foreach ($rows as &$row) {
            $row['document_type_id'] = $type->id;
        }
        unset($row);
        $page->set('data.attachments', $rows)->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseCount('documents', 2);
        $this->assertDatabaseCount('expenses', 1);
    }

    public function test_edit_main_save_persists_a_second_attachment_selected_with_native_upload(): void
    {
        $type = $this->type();
        $expense = Expense::factory()->registered()->create(['distribution_type' => 'equal_by_partner']);
        app(DocumentService::class)->upload($this->admin, $expense, $type, $this->pdf('primero.pdf'));
        $page = Livewire::test(EditExpense::class, ['record' => $expense->id]);
        $page->set('data.incomingAttachments.browser-file-key', $this->pdf('segundo.pdf'));
        $rows = $page->get('data.attachments') ?? [];
        foreach ($rows as &$row) {
            $row['document_type_id'] = $type->id;
        }
        unset($row);
        $url = ExpenseResource::getUrl('view', ['record' => $expense]);
        $page->set('data.attachments', $rows)->call('save')->assertHasNoFormErrors()->assertRedirect($url);
        $this->assertDatabaseCount('documents', 2);
        $this->get($url)->assertOk()->assertSee('primero.pdf')->assertSee('segundo.pdf');
    }

    public function test_distributed_expense_can_save_an_image_and_edit_button_is_visible(): void
    {
        $type = $this->type();
        $expense = Expense::factory()->distributed()->create(['distribution_type' => 'equal_by_partner']);
        $amount = $expense->amount;
        Livewire::test(ViewExpense::class, ['record' => $expense->id])
            ->assertActionVisible('edit');
        $page = Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->set('data.incomingAttachments', [UploadedFile::fake()->image('respaldo.png')]);
        $key = array_key_first($page->get('data.attachments'));
        $page->set("data.attachments.{$key}.document_type_id", $type->id)
            ->fillForm(['title' => 'Título actualizado', 'notes' => 'Nota actualizada'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame($amount, $expense->refresh()->amount);
        $this->assertSame('Título actualizado', $expense->title);
        $this->assertSame('Nota actualizada', $expense->notes);
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseHas('documentables', [
            'documentable_type' => $expense->getMorphClass(),
            'documentable_id' => $expense->id,
            'document_id' => Document::sole()->id,
        ]);
    }

    public function test_embedded_uploader_does_not_silently_discard_unsupported_string_state(): void
    {
        $expense = Expense::factory()->registered()->create();
        Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true])
            ->set('incomingFiles.browser-file-key', 'unexpected-file-reference.pdf')
            ->assertHasErrors('incomingFiles')
            ->assertSee('No se pudo recuperar el archivo temporal.');
    }

    public function test_explicit_document_save_accepts_a_second_native_upload_beside_an_existing_file(): void
    {
        $type = $this->type();
        $expense = Expense::factory()->registered()->create();
        app(DocumentService::class)->upload($this->admin, $expense, $type, $this->pdf('primero.pdf'));
        Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true])
            ->set('incomingFiles.browser-file-key', $this->pdf('segundo.pdf'))
            ->call('saveDocuments')->assertHasErrors('fileTypes.0')
            ->assertSee('Selecciona un tipo de documento para cada archivo.')
            ->set('fileTypes.0', $type->id)
            ->call('saveDocuments')->assertHasNoErrors()
            ->assertSee('primero.pdf')->assertSee('segundo.pdf');
        $this->assertDatabaseCount('documents', 2);
    }

    public function test_saved_document_manager_cannot_upload_a_separate_hidden_queue_in_parent_save_mode(): void
    {
        $expense = Expense::factory()->registered()->create();
        Livewire::test(DocumentManager::class, [
            'entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true, 'existingOnly' => true,
        ])->assertDontSee('Guardar documentos')
            ->set('files', [$this->pdf()])
            ->call('saveDocuments')->assertForbidden();
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_edit_main_save_requires_and_visibly_validates_the_second_files_type(): void
    {
        $type = $this->type();
        $expense = Expense::factory()->registered()->create(['distribution_type' => 'equal_by_partner']);
        app(DocumentService::class)->upload($this->admin, $expense, $type, $this->pdf('primero.pdf'));
        $page = Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->set('data.incomingAttachments.native-upload-key', $this->pdf('sin-tipo.pdf'));
        $key = array_key_first($page->get('data.attachments'));
        $page->fillForm(['title' => 'No guardar antes de validar documentos'])
            ->call('save')
            ->assertHasFormErrors(["attachments.{$key}.document_type_id"])
            ->assertNoRedirect();
        $error = $page->instance()->getErrorBag()->first("data.attachments.{$key}.document_type_id");
        $this->assertNotSame('', $error);
        $page->assertSee($error);
        $this->assertDatabaseCount('documents', 1);
        $this->assertNotSame('No guardar antes de validar documentos', $expense->fresh()->title);
        $page->set("data.attachments.{$key}.document_type_id", $type->id)
            ->call('save')->assertHasNoFormErrors()
            ->assertRedirect(ExpenseResource::getUrl('view', ['record' => $expense]));
        $this->assertDatabaseCount('documents', 2);
    }

    public function test_edit_accepts_serialized_livewire_temporary_state_but_not_arbitrary_file_paths(): void
    {
        $type = $this->type();
        $expense = Expense::factory()->registered()->create(['distribution_type' => 'equal_by_partner']);
        app(DocumentService::class)->upload($this->admin, $expense, $type, $this->pdf('primero.pdf'));
        $page = Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->set('data.incomingAttachments.native-upload-key', $this->pdf('serializado.pdf'));
        $rows = $page->get('data.attachments');
        $file = FinancialReceipt::previewFile(reset($rows)['file']);
        $serialized = $file->serializeForLivewireResponse();
        $this->assertSame($file->getFilename(), ExpenseAttachments::stagedFiles([$serialized], 'file')[0]->getFilename());
        $page->set('data.attachments', [])
            ->set('data.incomingAttachments.serialized-key', $serialized);
        $rows = $page->get('data.attachments');
        $this->assertCount(1, $rows);
        $key = array_key_first($rows);
        $page->set("data.attachments.{$key}.document_type_id", $type->id)
            ->call('save', false)->assertHasNoFormErrors()->assertNoRedirect();
        $this->assertDatabaseCount('documents', 2);
        $page->set('data.incomingAttachments.invalid-key', '../../private.pdf')
            ->assertHasErrors('data.incomingAttachments')
            ->assertSee('No se pudo recuperar el archivo temporal.');
    }

    public function test_edit_partial_failure_keeps_unsaved_rows_and_retry_does_not_duplicate_saved_files(): void
    {
        $type = $this->type();
        $type->update(['settings' => ['max_files' => 2]]);
        $expense = Expense::factory()->registered()->create(['distribution_type' => 'equal_by_partner']);
        app(DocumentService::class)->upload($this->admin, $expense, $type, $this->pdf('primero.pdf'));
        $page = Livewire::test(EditExpense::class, ['record' => $expense->id])
            ->set('data.incomingAttachments', [$this->pdf('segundo.pdf'), $this->pdf('tercero.pdf')]);
        $rows = $page->get('data.attachments');
        foreach ($rows as &$row) {
            $row['document_type_id'] = $type->id;
        }
        unset($row);
        $lastKey = array_key_last($rows);
        $page->set('data.attachments', $rows)->call('save')
            ->assertHasFormErrors(["attachments.{$lastKey}.file"])
            ->assertNoRedirect()
            ->assertNotified('Gasto guardado; documentos pendientes')
            ->assertSee('Se alcanzó el máximo de archivos para este tipo.')
            ->assertSee('segundo.pdf');
        $this->assertCount(1, $page->get('data.attachments'));
        $this->assertDatabaseCount('documents', 2);
        $type->update(['settings' => ['max_files' => 3]]);
        $page->call('save', false)->assertHasNoFormErrors()->assertSee('tercero.pdf');
        $page->call('save')->assertHasNoFormErrors()
            ->assertRedirect(ExpenseResource::getUrl('view', ['record' => $expense]));
        $this->assertDatabaseCount('documents', 3);
        $this->assertSame(1, Document::where('original_name', 'segundo.pdf')->count());
    }

    public function test_each_file_requires_an_available_type_and_unsupported_formats_are_rejected(): void
    {
        $type = $this->type();
        Livewire::test(CreateExpense::class)->fillForm($this->expenseData() + [
            'attachments' => [['file' => [$this->pdf()], 'document_type_id' => null]],
        ])->call('create')->assertHasFormErrors();
        $inactive = $this->type('Inactivo');
        $inactive->update(['is_active' => false]);
        Livewire::test(CreateExpense::class)->fillForm($this->expenseData() + [
            'attachments' => [['file' => [$this->pdf()], 'document_type_id' => $inactive->id]],
        ])->call('create')->assertHasFormErrors();
        Livewire::test(CreateExpense::class)->fillForm($this->expenseData() + [
            'attachments' => [['file' => [UploadedFile::fake()->createWithContent('archivo.docx', 'not an allowed document')], 'document_type_id' => $type->id]],
        ])->call('create')->assertHasFormErrors();

        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_new_attachment_and_legacy_receipt_do_not_duplicate_the_same_upload(): void
    {
        $type = $this->type();
        $component = Livewire::test(CreateExpense::class)->fillForm($this->expenseData() + [
            'receipt' => $this->pdf(), 'document_type_id' => $type->id,
        ]);
        $file = FinancialReceipt::previewFile($component->get('data.receipt'));
        $component->set('data.attachments', ['row' => ['file' => [$file], 'document_type_id' => $type->id]])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseCount('documentables', 1);
    }

    public function test_partial_document_failure_keeps_the_expense_and_warns_without_duplicating_successful_files(): void
    {
        $type = $this->type();
        $type->update(['settings' => ['max_files' => 1]]);
        Livewire::test(CreateExpense::class)->fillForm($this->expenseData() + [
            'attachments' => [
                ['file' => [$this->pdf('primero.pdf')], 'document_type_id' => $type->id],
                ['file' => [$this->pdf('pendiente.pdf')], 'document_type_id' => $type->id],
            ],
        ])->call('create')->assertHasNoFormErrors()->assertNotified('Gasto guardado; documentos pendientes');
        $this->assertDatabaseCount('expenses', 1);
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseHas('documents', ['original_name' => 'primero.pdf']);
    }

    public function test_preview_modal_and_download_work_for_a_pending_create_file(): void
    {
        $type = $this->type();
        $component = Livewire::test(CreateExpense::class)->fillForm([
            'attachments' => ['row' => ['file' => [$this->pdf()], 'document_type_id' => $type->id]],
        ]);
        $this->assertSame(1, preg_match_all('~<form(?:\s|>)~i', $component->html()));
        $component->assertActionExists(TestAction::make('previewAttachment')->schemaComponent('attachments.row.attachmentActions', 'form'))
            ->mountAction(TestAction::make('previewAttachment')->schemaComponent('attachments.row.attachmentActions', 'form'))
            ->assertActionMounted(TestAction::make('previewAttachment')->schemaComponent('attachments.row.attachmentActions', 'form'));
        $action = $component->instance()->getMountedAction();
        $this->assertNotNull($action);
        $this->assertTrue($action->shouldOpenModal());
        $this->assertStringContainsString('Vista previa de factura.pdf', $action->getModalContent()->render());

        $file = FinancialReceipt::previewFile($component->get('data.attachments.row.file'));
        $preview = ExpenseAttachments::temporaryPreview($file);
        $this->get($preview['previewUrl'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $component->unmountAction()
            ->callAction(TestAction::make('downloadAttachment')->schemaComponent('attachments.row.attachmentActions', 'form'))
            ->assertFileDownloaded('factura.pdf');
        $otherAdmin = User::factory()->create()->assignRole('admin');
        $this->actingAs($otherAdmin)->get($preview['previewUrl'])->assertForbidden();
    }

    public function test_edit_manager_is_inside_the_sheet_and_main_form_without_nested_forms(): void
    {
        $expense = Expense::factory()->registered()->create();
        app(DocumentService::class)->upload($this->admin, $expense, $this->type(), $this->pdf());
        $component = Livewire::test(EditExpense::class, ['record' => $expense->getRouteKey()])
            ->assertSeeLivewire(DocumentManager::class)
            ->assertSee('data-embedded-documents', false);
        $html = $component->html();
        $this->assertSame(1, preg_match_all('~<form(?:\s|>)~i', $html));
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//form//*[contains(concat(" ", normalize-space(@class), " "), " expense-sheet ")]//*[@data-embedded-documents]')->length);

        $manager = Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true]);
        $this->assertSame(0, preg_match_all('~<form(?:\s|>)~i', $manager->html()));
    }

    public function test_embedded_manager_saves_per_file_types_previews_downloads_and_removes(): void
    {
        $expense = Expense::factory()->registered()->create();
        $invoice = $this->type();
        $contract = $this->type('Contrato');
        $component = Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true])
            ->set('files', [$this->pdf('uno.pdf'), UploadedFile::fake()->image('dos.png')])
            ->call('saveDocuments')->assertHasErrors(['fileTypes.0', 'fileTypes.1'])
            ->set('fileTypes', [$invoice->id, $contract->id])
            ->call('previewPending', 0)->assertSee('Vista previa de uno.pdf')
            ->call('downloadPending', 0)->assertFileDownloaded('uno.pdf')
            ->call('saveDocuments')->assertHasNoErrors()
            ->assertSee('uno.pdf')->assertSee('dos.png');

        $this->assertDatabaseCount('documents', 2);
        $document = Document::where('original_name', 'uno.pdf')->sole();
        $component->call('previewDocument', $document->id)
            ->assertDispatched('open-modal')->assertSee('Vista previa de uno.pdf');
        $this->get(route('documents.file', [$document, 'download']))->assertOk()->assertHeader('content-disposition', 'attachment; filename=uno.pdf');
        $component->call('remove', $document->id)->assertHasNoErrors()->assertDontSee('uno.pdf');
        $this->assertSoftDeleted($document);
        $secondDocument = Document::where('original_name', 'dos.png')->sole();
        $this->assertSame($contract->id, $secondDocument->document_type_id);
        $component->set('replacement', $this->pdf('reemplazo.pdf'))->call('replace', $secondDocument->id)
            ->assertHasNoErrors()->assertSee('reemplazo.pdf')->assertDontSee('dos.png');
    }

    public function test_embedded_pending_remove_and_cross_entity_or_owner_access_remain_protected(): void
    {
        $expense = Expense::factory()->registered()->create();
        $other = Expense::factory()->registered()->create();
        $type = $this->type();
        $document = app(DocumentService::class)->upload($this->admin, $other, $type, $this->pdf());
        $component = Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true])
            ->set('files', [$this->pdf()])
            ->set('fileTypes', [$type->id])
            ->call('removePending', 0)->assertSet('files', [])->assertSet('fileTypes', []);
        $component->call('previewDocument', $document->id)->assertNotFound();
        Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true])
            ->call('remove', $document->id)->assertNotFound();
        $owner = User::factory()->create()->assignRole('propietario');
        $this->actingAs($owner);
        Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true])->assertForbidden();
        $this->get(route('documents.file', [$document, 'download']))->assertForbidden();
        $this->get(route('documents.file', [$document, 'preview']))->assertForbidden();
    }

    public function test_embedded_partial_upload_retries_only_the_unsaved_rows(): void
    {
        $expense = Expense::factory()->registered()->create();
        $type = $this->type();
        $type->update(['settings' => ['max_files' => 1]]);
        $component = Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true])
            ->set('files', [$this->pdf('primero.pdf'), $this->pdf('segundo.pdf')])
            ->set('fileTypes', [$type->id, $type->id])
            ->call('saveDocuments')->assertHasErrors('file');
        $this->assertArrayNotHasKey(0, $component->get('files'));
        $this->assertArrayHasKey(1, $component->get('files'));
        $component->call('saveDocuments')->assertHasErrors('file');
        $this->assertDatabaseCount('documents', 1);
        $this->assertDatabaseHas('documents', ['original_name' => 'primero.pdf']);
    }

    public function test_embedded_mode_cannot_be_changed_by_the_client(): void
    {
        $expense = Expense::factory()->registered()->create();
        $component = Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true]);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('embedded', false);
    }

    public function test_embedded_upload_and_replacement_reuse_native_file_upload_without_nested_forms(): void
    {
        $expense = Expense::factory()->registered()->create();
        $type = $this->type();
        $manager = Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true]);
        $this->assertInstanceOf(FileUpload::class, $manager->instance()->form->getComponents()[0]);
        $this->assertInstanceOf(FileUpload::class, $manager->instance()->replacementForm->getComponents()[0]);
        $manager->set('incomingFiles', [$this->pdf('nativo.pdf')])
            ->assertSet('files', fn (array $files): bool => count($files) === 1)
            ->assertSet('incomingFiles', [])
            ->set('fileTypes', [$type->id])->call('saveDocuments')->assertHasNoErrors();
        $document = Document::sole();
        $manager->call('beginReplacement', $document->id)->assertDispatched('open-modal')
            ->set('replacement', [$this->pdf('reemplazo-nativo.pdf')])
            ->call('replaceSelected')->assertHasNoErrors()->assertSee('reemplazo-nativo.pdf');
        $this->assertSame(0, preg_match_all('~<form(?:\s|>)~i', $manager->html()));
    }

    public function test_compact_document_rows_prioritize_type_and_have_only_accessible_icon_actions(): void
    {
        $expense = Expense::factory()->registered()->create();
        $name = str_repeat('nombre-largo-', 12).'.pdf';
        app(DocumentService::class)->upload($this->admin, $expense, $this->type('Tipo prioritario'), $this->pdf($name));
        $manager = Livewire::test(DocumentManager::class, ['entity' => $expense, 'moduleKey' => 'finanzas', 'embedded' => true]);
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$manager->html());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//h3[normalize-space(.)="Archivos adjuntos"]')->length);
        $rows = $xpath->query('//*[@role="listitem" and contains(@class, "expense-document-row")]');
        $this->assertSame(1, $rows->length);
        $row = $rows->item(0);
        $firstColumn = $xpath->query('./*', $row)->item(0);
        $this->assertSame('Tipo prioritario', trim($firstColumn->textContent));
        $this->assertSame(1, $xpath->query('.//strong[@title="'.$name.'"]', $row)->length);
        $actions = $xpath->query('.//*[contains(@class,"expense-document-actions")]/*', $row);
        $this->assertSame(4, $actions->length);
        foreach ($actions as $action) {
            $this->assertNotSame('', $action->getAttribute('aria-label'));
            $this->assertNotSame('', $action->getAttribute('title'));
            $this->assertSame('', trim($action->textContent));
        }

        $create = Livewire::test(CreateExpense::class);
        $createDom = new \DOMDocument;
        @$createDom->loadHTML('<?xml encoding="UTF-8">'.$create->html());
        $this->assertSame(1, (new \DOMXPath($createDom))->query('//h3[normalize-space(.)="Archivos adjuntos"]')->length);
        $repeater = $create->instance()->form->getComponent('attachments');
        $this->assertTrue($repeater->isCompact());
        $this->assertCount(3, $repeater->getTableColumns());
    }

    public function test_non_renderable_format_has_metadata_and_download_but_never_an_external_viewer(): void
    {
        $html = view('filament.documents.file-preview', ['preview' => [
            'name' => 'tabla.xlsx', 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'size' => 1024,
            'previewUrl' => '/not-rendered', 'downloadUrl' => '/private-download',
        ]])->render();
        $this->assertStringContainsString('Excel', $html);
        $this->assertStringContainsString('no tiene vista previa integrada', $html);
        $this->assertStringContainsString('/private-download', $html);
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringNotContainsString('<img', $html);
    }
}
