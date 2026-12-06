<?php

namespace Tests\Feature;

use App\Domain\Documents\Services\DocumentStorageService;
use App\Domain\Expenses\Services\ExpenseFundingPaymentService;
use App\Jobs\PurgeDetachedDocument;
use App\Models\Document;
use App\Models\Documentable;
use App\Models\DocumentType;
use App\Models\ExpenseFundingPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PurgeDetachedDocumentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate:fresh');
        config(['queue.default' => 'sync']);
        Storage::fake('documents');
        Role::findOrCreate('super_admin', 'web');
        $this->actingAs(User::factory()->create()->assignRole('super_admin'));
    }

    public function test_deleting_egress_physically_removes_its_exclusive_attachment_after_commit(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        $document = $this->createDocument($payment);

        app(ExpenseFundingPaymentService::class)->delete($payment);

        $this->assertModelMissing($payment);
        $this->assertFalse(Document::withTrashed()->whereKey($document->id)->exists());
        $this->assertSame(0, $document->links()->count());
        Storage::disk('documents')->assertMissing($document->file_path);

        app()->call([new PurgeDetachedDocument($document->id), 'handle']);
        Storage::disk('documents')->assertMissing($document->file_path);
    }

    public function test_already_soft_deleted_attachment_is_also_physically_removed(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        $document = $this->createDocument($payment);
        $document->delete();

        app(ExpenseFundingPaymentService::class)->delete($payment);

        $this->assertFalse(Document::withTrashed()->whereKey($document->id)->exists());
        Storage::disk('documents')->assertMissing($document->file_path);
    }

    public function test_rollback_does_not_remove_files_or_documents(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        $document = $this->createDocument($payment);

        try {
            DB::transaction(function () use ($payment, $document): void {
                app(ExpenseFundingPaymentService::class)->delete($payment);
                Storage::disk('documents')->assertExists($document->file_path);

                throw new RuntimeException('Rollback de prueba');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Rollback de prueba', $exception->getMessage());
        }

        $this->assertModelExists($payment);
        $this->assertFalse($document->fresh()->trashed());
        $this->assertSame(1, $document->links()->count());
        Storage::disk('documents')->assertExists($document->file_path);
    }

    public function test_shared_attachment_is_not_physically_removed(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        $document = $this->createDocument($payment);
        $other = ExpenseFundingPayment::factory()->create();
        Documentable::create([
            'document_id' => $document->id, 'documentable_type' => $other->getMorphClass(),
            'documentable_id' => $other->id,
        ]);

        app(ExpenseFundingPaymentService::class)->delete($payment);
        app()->call([new PurgeDetachedDocument($document->id), 'handle']);

        $this->assertModelExists($document);
        $this->assertSame(1, $document->links()->count());
        Storage::disk('documents')->assertExists($document->file_path);
    }

    public function test_purge_protects_soft_deleted_documents_that_still_have_links(): void
    {
        $payment = ExpenseFundingPayment::factory()->voided()->create();
        $document = $this->createDocument($payment);
        $document->delete();

        app()->call([new PurgeDetachedDocument($document->id), 'handle']);

        $this->assertSoftDeleted($document);
        Storage::disk('documents')->assertExists($document->file_path);
    }

    public function test_missing_file_does_not_prevent_finishing_a_purge(): void
    {
        $document = $this->createDocument();
        $document->delete();
        Storage::disk('documents')->delete($document->file_path);

        app()->call([new PurgeDetachedDocument($document->id), 'handle']);

        $this->assertFalse(Document::withTrashed()->whereKey($document->id)->exists());
    }

    public function test_storage_failure_keeps_document_metadata_for_retry(): void
    {
        $document = $this->createDocument();
        $document->delete();
        $this->mock(DocumentStorageService::class)->shouldReceive('delete')
            ->once()->with($document->file_path)->andThrow(new RuntimeException('Storage no disponible'));

        try {
            app()->call([new PurgeDetachedDocument($document->id), 'handle']);
            $this->fail('El fallo de storage debe permitir reintentar la purga.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Storage no disponible', $exception->getMessage());
        }

        $this->assertSoftDeleted($document);
        Storage::disk('documents')->assertExists($document->file_path);
    }

    public function test_silent_storage_failure_does_not_delete_metadata(): void
    {
        $document = $this->createDocument();
        $document->delete();
        $this->mock(DocumentStorageService::class)->shouldReceive('delete')
            ->once()->with($document->file_path)->andReturnNull();

        try {
            app()->call([new PurgeDetachedDocument($document->id), 'handle']);
            $this->fail('No se debe eliminar metadata si el archivo sigue existiendo.');
        } catch (RuntimeException $exception) {
            $this->assertSame('No se pudo eliminar el archivo físico del adjunto.', $exception->getMessage());
        }

        $this->assertSoftDeleted($document);
        Storage::disk('documents')->assertExists($document->file_path);
    }

    public function test_invalid_storage_path_is_never_deleted(): void
    {
        $document = $this->createDocument();
        $protectedPath = 'otro-archivo.pdf';
        Storage::disk('documents')->put($protectedPath, 'No borrar');
        $document->update(['file_path' => $protectedPath]);
        $document->delete();

        try {
            app()->call([new PurgeDetachedDocument($document->id), 'handle']);
            $this->fail('Solo se pueden eliminar rutas documentales válidas.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Ruta documental inválida.', $exception->getMessage());
        }

        $this->assertSoftDeleted($document);
        Storage::disk('documents')->assertExists($protectedPath);
    }

    public function test_purge_cannot_run_before_transaction_commits(): void
    {
        $document = $this->createDocument();
        $document->delete();

        try {
            DB::transaction(fn () => app()->call([new PurgeDetachedDocument($document->id), 'handle']));
            $this->fail('No se deben eliminar archivos físicos antes del commit.');
        } catch (LogicException $exception) {
            $this->assertSame('La purga física solo se puede ejecutar después del commit.', $exception->getMessage());
        }

        $this->assertSoftDeleted($document);
        Storage::disk('documents')->assertExists($document->file_path);
    }

    private function createDocument(?ExpenseFundingPayment $payment = null): Document
    {
        $type = DocumentType::create(['name' => fake()->unique()->word(), 'default_visibility' => 'admin']);
        $name = Str::uuid().'.pdf';
        $document = Document::create([
            'document_type_id' => $type->id, 'original_name' => 'comprobante.pdf',
            'stored_name' => $name, 'disk' => 'documents',
            'file_path' => 'communities/1/documents/'.$name, 'mime_type' => 'application/pdf',
            'file_size' => 14, 'uploaded_by' => auth()->id(), 'visibility' => 'admin',
        ]);
        Storage::disk('documents')->put($document->file_path, "%PDF-1.4\nfile");

        if ($payment !== null) {
            Documentable::create([
                'document_id' => $document->id, 'documentable_type' => $payment->getMorphClass(),
                'documentable_id' => $payment->id,
            ]);
        }

        return $document;
    }
}
