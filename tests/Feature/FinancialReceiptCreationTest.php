<?php

namespace Tests\Feature;

use App\Domain\Documents\Services\DocumentService;
use App\Filament\Admin\Resources\CollectionResource\Pages\CreateCollection;
use App\Filament\Admin\Resources\ExpenseFundingPayments\Pages\ListExpenseFundingPayments;
use App\Filament\Admin\Resources\ExpenseResource\Pages\CreateExpense;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ListExpenses;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ViewExpense;
use App\Filament\Admin\Resources\ExpenseResource\RelationManagers\FundingCollectionsRelationManager;
use App\Filament\Forms\FinancialReceipt;
use App\Filament\Owner\Resources\Collections\Pages\CreateCollection as CreateOwnerCollection;
use App\Models\Collection;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseFundingPayment;
use App\Models\Propietario;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FinancialReceiptCreationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh');
        Storage::fake('documents');
        Role::findOrCreate('admin', 'web');
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function receiptType(): DocumentType
    {
        $type = DocumentType::create(['name' => 'Comprobante financiero', 'default_visibility' => 'admin']);
        $type->modules()->create(['module_key' => 'finanzas']);

        return $type;
    }

    private function assertReceiptLinkedTo(Model $record): void
    {
        $document = Document::query()->sole();
        $this->assertDatabaseHas('documentables', [
            'document_id' => $document->id,
            'documentable_type' => $record->getMorphClass(),
            'documentable_id' => $record->id,
        ]);
        Storage::disk('documents')->assertExists($document->file_path);
    }

    public function test_expense_creation_attaches_receipt_to_first_recurring_instance(): void
    {
        $type = $this->receiptType();
        $category = ExpenseCategory::factory()->create();

        Livewire::test(CreateExpense::class)->fillForm([
            'title' => 'Gasto con factura',
            'expense_category_id' => $category->id,
            'amount' => 1000,
            'expense_date' => today()->subMonth()->toDateString(),
            'distribution_type' => 'equal_by_partner',
            'is_recurring' => true,
            'recurrence_end_date' => today()->toDateString(),
            'receipt' => UploadedFile::fake()->createWithContent('factura.pdf', "%PDF-1.4\nfile"),
            'document_type_id' => $type->id,
        ])->call('create')->assertHasNoFormErrors();

        $expense = Expense::query()->whereNull('parent_expense_id')->sole();
        $this->assertReceiptLinkedTo($expense);
        $this->assertSame(1, $expense->children()->count());
    }

    public function test_expense_creation_uses_full_available_width(): void
    {
        $this->assertSame(Width::Full, Livewire::test(CreateExpense::class)->instance()->getMaxContentWidth());
    }

    public function test_collection_creation_attaches_receipt(): void
    {
        $type = $this->receiptType();
        $owner = Propietario::factory()->create();

        Livewire::test(CreateCollection::class)
            ->fillForm([
                'propietario_id' => $owner->id,
                'amount' => 1000,
                'collection_date' => today()->toDateString(),
                'collection_method' => 'transferencia',
            ])
            ->set('collectionFiles', [UploadedFile::fake()->createWithContent('pago.pdf', "%PDF-1.4\nfile")])
            ->set('collectionFileTypes', [$type->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertReceiptLinkedTo(Collection::query()->sole());
    }

    public function test_outflow_registration_attaches_receipt(): void
    {
        $type = $this->receiptType();
        Collection::factory()->create(['amount' => 5000, 'applied_amount' => 0, 'unapplied_amount' => 5000]);
        $expense = Expense::factory()->distributed()->create(['amount' => 1000, 'funded_amount' => 0]);

        Livewire::test(ListExpenseFundingPayments::class)->callTableAction('register_outflow', data: [
            'expense_id' => $expense->id,
            'amount' => 500,
            'payment_date' => today()->toDateString(),
            'receipt' => UploadedFile::fake()->createWithContent('egreso.pdf', "%PDF-1.4\nfile"),
            'document_type_id' => $type->id,
        ])->assertHasNoTableActionErrors();

        $this->assertReceiptLinkedTo(ExpenseFundingPayment::query()->sole());
    }

    public function test_expense_quick_payment_attaches_receipt_to_outflow(): void
    {
        $type = $this->receiptType();
        Collection::factory()->create(['amount' => 5000, 'applied_amount' => 0, 'unapplied_amount' => 5000]);
        $expense = Expense::factory()->distributed()->create(['amount' => 1000, 'funded_amount' => 0]);

        Livewire::test(ListExpenses::class)->callTableAction('register_funding_payment', $expense, [
            'amount' => 500,
            'receipt' => UploadedFile::fake()->createWithContent('rapido.pdf', "%PDF-1.4\nfile"),
            'document_type_id' => $type->id,
        ])->assertHasNoTableActionErrors();

        $this->assertReceiptLinkedTo(ExpenseFundingPayment::query()->sole());
    }

    public function test_expense_relation_payment_attaches_receipt_to_outflow(): void
    {
        $type = $this->receiptType();
        Collection::factory()->create(['amount' => 5000, 'applied_amount' => 0, 'unapplied_amount' => 5000]);
        $expense = Expense::factory()->distributed()->create(['amount' => 1000, 'funded_amount' => 0]);

        Livewire::test(FundingCollectionsRelationManager::class, [
            'ownerRecord' => $expense,
            'pageClass' => ViewExpense::class,
        ])->callTableAction('create', data: [
            'amount' => 500,
            'payment_date' => today()->toDateString(),
            'receipt' => UploadedFile::fake()->createWithContent('desde-gasto.pdf', "%PDF-1.4\nfile"),
            'document_type_id' => $type->id,
        ])->assertHasNoTableActionErrors();

        $this->assertReceiptLinkedTo(ExpenseFundingPayment::query()->sole());
    }

    public function test_receipt_requires_type_and_invalid_financial_form_creates_neither_record_nor_document(): void
    {
        $category = ExpenseCategory::factory()->create();

        Livewire::test(CreateExpense::class)->fillForm([
            'title' => 'Sin tipo',
            'expense_category_id' => $category->id,
            'amount' => 1000,
            'expense_date' => today()->toDateString(),
            'distribution_type' => 'equal_by_partner',
            'receipt' => UploadedFile::fake()->createWithContent('factura.pdf', "%PDF-1.4\nfile"),
        ])->call('create')->assertHasFormErrors(['document_type_id']);

        $this->assertDatabaseCount('expenses', 0);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_failed_receipt_upload_does_not_repeat_or_rollback_financial_record(): void
    {
        $type = $this->receiptType();
        $owner = Propietario::factory()->create();
        $this->mock(DocumentService::class)->shouldReceive('upload')->once()->andThrow(new \RuntimeException('Storage unavailable'));

        Livewire::test(CreateCollection::class)
            ->fillForm([
                'propietario_id' => $owner->id,
                'amount' => 1000,
                'collection_date' => today()->toDateString(),
                'collection_method' => 'transferencia',
            ])
            ->set('collectionFiles', [UploadedFile::fake()->createWithContent('pago.pdf', "%PDF-1.4\nfile")])
            ->set('collectionFileTypes', [$type->id])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('Recaudación guardada; documentos pendientes');

        $this->assertDatabaseCount('collections', 1);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_outflow_without_receipt_remains_optional(): void
    {
        Collection::factory()->create(['amount' => 5000, 'applied_amount' => 0, 'unapplied_amount' => 5000]);
        $expense = Expense::factory()->distributed()->create(['amount' => 1000, 'funded_amount' => 0]);

        Livewire::test(ListExpenseFundingPayments::class)->callTableAction('register_outflow', data: [
            'expense_id' => $expense->id,
            'amount' => 500,
            'payment_date' => today()->toDateString(),
        ])->assertHasNoTableActionErrors()->assertNotified('Egreso registrado correctamente');

        $this->assertDatabaseCount('expense_funding_payments', 1);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_failed_outflow_receipt_does_not_show_success_notification(): void
    {
        $type = $this->receiptType();
        Collection::factory()->create(['amount' => 5000, 'applied_amount' => 0, 'unapplied_amount' => 5000]);
        $expense = Expense::factory()->distributed()->create(['amount' => 1000, 'funded_amount' => 0]);
        $this->mock(DocumentService::class)->shouldReceive('upload')->once()->andThrow(new \RuntimeException('Storage unavailable'));

        Livewire::test(ListExpenseFundingPayments::class)->callTableAction('register_outflow', data: [
            'expense_id' => $expense->id,
            'amount' => 500,
            'payment_date' => today()->toDateString(),
            'receipt' => UploadedFile::fake()->createWithContent('egreso.pdf', "%PDF-1.4\nfile"),
            'document_type_id' => $type->id,
        ])->assertHasNoTableActionErrors()->assertNotified('Registro guardado; comprobante pendiente')
            ->assertNotNotified('Egreso registrado correctamente');

        $this->assertDatabaseCount('expense_funding_payments', 1);
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_pdf_receipt_has_inline_preview_restricted_to_its_uploader(): void
    {
        $admin = auth()->user();
        $component = Livewire::test(CreateCollection::class)
            ->set('collectionFiles', [UploadedFile::fake()->createWithContent('comprobante.pdf', "%PDF-1.4\nfile")]);

        $file = FinancialReceipt::previewFile($component->get('collectionFiles')[0] ?? null);
        $this->assertNotNull($file);
        $url = URL::temporarySignedRoute('financial-receipts.preview', now()->addMinutes(15), [
            'filename' => $file->getFilename(), 'user' => $admin->id,
        ]);

        $this->get($url)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename='.$file->getFilename())
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs(User::factory()->create()->assignRole('admin'))
            ->get($url)->assertForbidden();
        Role::findOrCreate('propietario', 'web');
        $this->actingAs(User::factory()->create()->assignRole('propietario'))
            ->get($url)->assertForbidden();
        $this->actingAs($admin)
            ->get($url.'&user=999')->assertForbidden();
        $this->get('/financial-receipts/preview/'.$file->getFilename().'?user='.$admin->id)
            ->assertForbidden();

        foreach (['pdf', 'bin'] as $extension) {
            $invalidFilename = str_repeat('a', 40).'.'.$extension;
            Storage::disk('tmp-for-tests')->put('livewire-tmp/'.$invalidFilename, 'not a pdf');
            $this->get(URL::temporarySignedRoute('financial-receipts.preview', now()->addMinutes(15), [
                'filename' => $invalidFilename, 'user' => $admin->id,
            ]))->assertNotFound();
        }
    }

    public function test_owner_uploader_can_preview_their_own_receipt_but_not_another_users(): void
    {
        Role::findOrCreate('propietario', 'web');
        $owner = User::factory()->create()->assignRole('propietario');
        Propietario::factory()->create(['user_id' => $owner->id]);
        $other = User::factory()->create()->assignRole('propietario');

        Filament::setCurrentPanel(Filament::getPanel('owner'));
        $this->actingAs($owner);

        $component = Livewire::test(CreateOwnerCollection::class)
            ->fillForm(['receipt' => UploadedFile::fake()->createWithContent(
                'comprobante.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lS8AAAAASUVORK5CYII='),
            )]);
        $file = FinancialReceipt::previewFile($component->get('data.receipt'));
        $this->assertNotNull($file);

        $url = URL::temporarySignedRoute('financial-receipts.preview', now()->addMinutes(15), [
            'filename' => $file->getFilename(), 'user' => $owner->id,
        ]);

        $this->actingAs($owner)->get($url)->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->actingAs($other)->get($url)->assertForbidden();
    }

    public function test_image_receipt_shows_preview_before_creating_record(): void
    {
        Livewire::test(CreateExpense::class)
            ->fillForm(['receipt' => UploadedFile::fake()->createWithContent(
                'comprobante.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lS8AAAAASUVORK5CYII='),
            )])
            ->assertSee('Vista previa del comprobante');

        $this->assertDatabaseCount('expenses', 0);
    }
}
