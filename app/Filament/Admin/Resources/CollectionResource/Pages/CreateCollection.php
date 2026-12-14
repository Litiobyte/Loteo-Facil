<?php

namespace App\Filament\Admin\Resources\CollectionResource\Pages;

use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Domain\Documents\Services\DocumentService;
use App\Filament\Admin\Resources\CollectionResource;
use App\Filament\Forms\ExpenseAttachments;
use App\Filament\Forms\FinancialReceipt;
use App\Models\Document;
use App\Models\DocumentType;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CreateCollection extends CreateRecord
{
    use WithFileUploads;

    protected static string $resource = CollectionResource::class;

    /** @var array<int, TemporaryUploadedFile> */
    public array $collectionUploads = [];

    /** @var array<int, TemporaryUploadedFile> */
    public array $collectionFiles = [];

    /** @var array<int, int|string|null> */
    public array $collectionFileTypes = [];

    /** @var array{name:string,mime:string,size:int,previewUrl:string,downloadUrl:null}|array{} */
    public array $collectionPreview = [];

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function updatedCollectionUploads(): void
    {
        foreach (ExpenseAttachments::stagedFiles($this->collectionUploads, 'collectionUploads') as $file) {
            $alreadyStaged = collect($this->collectionFiles)->contains(
                fn ($pending): bool => $pending instanceof TemporaryUploadedFile && $pending->getFilename() === $file->getFilename(),
            );

            if (! $alreadyStaged) {
                $this->collectionFiles[] = $file;
                $this->collectionFileTypes[] = null;
            }
        }

        $this->collectionUploads = [];
    }

    public function removeCollectionPending(int $index): void
    {
        unset($this->collectionFiles[$index], $this->collectionFileTypes[$index]);
        $this->collectionFiles = array_values($this->collectionFiles);
        $this->collectionFileTypes = array_values($this->collectionFileTypes);
        $this->collectionPreview = [];
    }

    public function previewCollectionPending(int $index): void
    {
        $file = FinancialReceipt::previewFile($this->collectionFiles[$index] ?? null);
        abort_unless($file instanceof TemporaryUploadedFile, 404);
        $this->collectionPreview = ExpenseAttachments::temporaryPreview($file);
        $this->dispatch('open-modal', id: 'collection-create-document-preview');
    }

    public function downloadCollectionPending(int $index): BinaryFileResponse
    {
        $file = FinancialReceipt::previewFile($this->collectionFiles[$index] ?? null);
        abort_unless($file instanceof TemporaryUploadedFile, 404);

        return ExpenseAttachments::download($file);
    }

    /**
     * @return array<int, string>
     */
    public function getCollectionDocumentTypes(): array
    {
        return DocumentType::query()
            ->where('community_id', 1)
            ->where('is_active', true)
            ->whereHas('modules', fn ($query) => $query->where('module_key', 'finanzas'))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->validateCollectionPendingDocuments();

        $data['status'] = CollectionStatus::PendingApplication;
        $data['confirmation_status'] = CollectionConfirmationStatus::Confirmed;
        $data['submitted_by_owner'] = false;
        $data['applied_amount'] = 0;
        $data['unapplied_amount'] = (float) ($data['amount'] ?? 0);
        $data['created_by'] = auth()->id();

        return $data;
    }

    protected function validateCollectionPendingDocuments(): void
    {
        $types = $this->getCollectionDocumentTypes();
        $rules = [];
        $messages = [];

        foreach ($this->collectionFiles as $index => $file) {
            $rules["collectionFiles.{$index}"] = ['required', 'file'];
            $rules["collectionFileTypes.{$index}"] = ['required', 'integer', 'in:'.implode(',', array_keys($types))];
            $messages["collectionFileTypes.{$index}.required"] = 'Selecciona un tipo de documento para cada archivo.';
            $messages["collectionFileTypes.{$index}.in"] = 'El tipo seleccionado no está disponible.';
        }

        if ($rules !== []) {
            $this->validate($rules, $messages);
        }
    }

    protected function afterCreate(): void
    {
        if ($this->collectionFiles === []) {
            return;
        }

        Gate::authorize('create', Document::class);

        $failed = [];
        $saved = 0;

        foreach ($this->collectionFiles as $index => $file) {
            $file = FinancialReceipt::previewFile($file);
            $typeId = $this->collectionFileTypes[$index] ?? null;

            if (! $file instanceof TemporaryUploadedFile || blank($typeId)) {
                continue;
            }

            try {
                app(DocumentService::class)->upload(
                    auth()->user(),
                    $this->record,
                    DocumentType::query()->findOrFail($typeId),
                    $file,
                );
                $saved++;
            } catch (\Throwable $exception) {
                report($exception);
                $failed[] = $file->getClientOriginalName();
            }
        }

        $this->collectionFiles = [];
        $this->collectionFileTypes = [];

        if ($failed !== []) {
            Notification::make()
                ->warning()
                ->title('Recaudación guardada; documentos pendientes')
                ->body('La recaudación quedó guardada. Adjunta desde su detalle los archivos pendientes: '.implode(', ', $failed))
                ->persistent()
                ->send();
        } elseif ($saved > 0) {
            Notification::make()
                ->success()
                ->title('Documentos adjuntados')
                ->body($saved === 1 ? 'Se guardó 1 documento.' : "Se guardaron {$saved} documentos.")
                ->send();
        }
    }
}
