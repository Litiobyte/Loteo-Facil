<?php

namespace App\Livewire;

use App\Domain\Documents\Services\DocumentAuthorizationService;
use App\Domain\Documents\Services\DocumentService;
use App\Filament\Forms\ExpenseAttachments;
use App\Filament\Forms\FinancialReceipt;
use App\Models\Document;
use App\Models\Documentable;
use App\Models\DocumentCategory;
use App\Models\DocumentType;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentManager extends Component implements HasForms
{
    use InteractsWithForms;
    use WithFileUploads;
    use WithPagination;

    #[Locked]
    public string $entityClass;

    #[Locked]
    public int $entityId;

    #[Locked]
    public string $moduleKey;

    #[Locked]
    public bool $multiple = true;

    #[Locked]
    public bool $required = false;

    #[Locked]
    public bool $readOnly = false;

    #[Locked]
    public bool $embedded = false;

    #[Locked]
    public bool $existingOnly = false;

    #[Locked]
    public string $heading = 'Documentos y comprobantes';

    #[Locked]
    public string $description = 'Suba los documentos y comprobantes asociados a este registro.';

    #[Locked]
    public string $variant = 'default';

    #[Locked]
    public array $preview = [];

    public array $fileTypes = [];

    public ?int $categoryId = null;

    public ?array $incomingFiles = [];

    #[Locked]
    public ?int $replacementDocumentId = null;

    public ?int $typeId = null;

    public array $files = [];

    public $singleFile = null;

    public $replacement = null;

    public function mount(Model $entity, string $moduleKey, bool $multiple = true, bool $required = false, bool $readOnly = false, bool $embedded = false, bool $existingOnly = false, ?int $categoryId = null, ?string $heading = null, ?string $description = null, string $variant = 'default'): void
    {
        abort_unless($entity->exists && DocumentService::moduleFor($entity::class) === $moduleKey, 404);
        $this->entityClass = $entity::class;
        $this->entityId = $entity->getKey();
        $this->moduleKey = $moduleKey;
        $this->multiple = $multiple;
        $this->required = $required;
        $this->readOnly = $readOnly;
        $this->embedded = $embedded;
        $this->existingOnly = $existingOnly;
        $this->categoryId = $categoryId;
        $this->heading = $heading ?: $this->heading;
        $this->description = $description ?: $this->description;
        $this->variant = $variant;
        $this->entity();
        if ($embedded) {
            $this->form->fill(['categoryId' => $this->categoryId]);
            $this->replacementForm->fill();
        }
    }

    protected function getForms(): array
    {
        return ['form', 'replacementForm'];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('incomingFiles')
                ->label(fn (): string => $this->variant === 'collection' ? 'Archivos' : 'Adjuntar archivos')
                ->helperText('PDF, JPG, PNG o WEBP · Máximo 10 MB por archivo · Hasta 20 archivos por carga. Límites del servidor: '.ini_get('upload_max_filesize').' por archivo y '.ini_get('post_max_size').' por solicitud.')
                ->multiple()
                ->disk('local')
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(10240)
                ->maxFiles(20)
                ->storeFiles(false)
                ->preventFilePathTampering()
                ->previewable(false)
                ->live()
                ->afterStateUpdated(function (FileUpload $component, mixed $state): void {
                    foreach (ExpenseAttachments::stagedFiles($state, 'incomingFiles') as $file) {
                        $alreadyStaged = collect($this->files)->contains(fn ($pending): bool => $pending instanceof TemporaryUploadedFile && $pending->getFilename() === $file->getFilename());
                        if (! $alreadyStaged) {
                            $this->files[] = $file;
                        }
                    }
                    $component->state([]);
                })
                ->extraAttributes(fn (): array => $this->variant === 'collection' ? ['class' => 'lf-doc-hidden-upload'] : []),
            Select::make('categoryId')->label('Categoría de los archivos')->placeholder('Sin categoría')
                ->options(fn (): array => DocumentCategory::options())
                ->visible(fn (): bool => $this->moduleKey === 'comunidad')->searchable(),
        ]);
    }

    public function replacementForm(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('replacement')
                ->label('Archivo de reemplazo')
                ->disk('local')
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(10240)
                ->storeFiles(false)
                ->preventFilePathTampering()
                ->previewable(false),
        ]);
    }

    public function beginReplacement(int $documentId): void
    {
        abort_if($this->readOnly, 403);
        $document = $this->document($documentId);
        Gate::authorize('update', $document);
        $this->replacementDocumentId = $documentId;
        $this->replacementForm->fill();
        $this->dispatch('open-modal', id: 'document-replacement-'.$this->getId());
    }

    public function startReplace(int $documentId): void
    {
        abort_if($this->readOnly, 403);
        $document = $this->document($documentId);
        Gate::authorize('update', $document);
        $this->replacementDocumentId = $documentId;
        $this->replacement = null;
        $this->resetValidation('replacement');
    }

    public function openReplace(int $documentId): void
    {
        $this->startReplace($documentId);
    }

    public function cancelReplace(): void
    {
        $this->replacementDocumentId = null;
        $this->replacement = null;
        $this->resetValidation('replacement');
    }

    public function replaceSelected(): void
    {
        abort_unless($this->replacementDocumentId, 404);
        $this->replace($this->replacementDocumentId);
        $this->dispatch('close-modal', id: 'document-replacement-'.$this->getId());
    }

    public function saveDocuments(): void
    {
        abort_if($this->readOnly || $this->existingOnly, 403);
        $entity = $this->entity();
        Gate::authorize('create', Document::class);
        $this->resetValidation();
        $rules = ['categoryId' => ['nullable', Rule::exists('document_categories', 'id')->where('community_id', 1)]];
        if (! $this->embedded) {
            $rules['typeId'] = ['required', 'integer'];
        }
        $rules += $this->multiple
            ? ['files' => ['required', 'array', 'min:1', 'max:20'], 'files.*' => ['required', 'file']]
            : ['singleFile' => ['required', 'file']];
        if ($this->embedded) {
            foreach (array_keys($this->files) as $index) {
                $rules["fileTypes.{$index}"] = ['required', 'integer'];
            }
        }
        $this->validate($rules, [
            'fileTypes.*.required' => 'Selecciona un tipo de documento para cada archivo.',
            'files.required' => 'No hay archivos listos para guardar. Selecciona los archivos y espera a que termine su carga temporal.',
            'files.*.uploaded' => 'No se pudo recibir uno de los archivos. Vuelve a seleccionarlo y verifica el límite de tamaño del servidor.',
        ]);
        $type = $this->embedded ? null : DocumentType::query()->where('community_id', 1)->findOrFail($this->typeId);
        $savedCount = 0;
        $failedCount = 0;
        foreach ($this->multiple ? $this->files : [$this->singleFile] as $index => $file) {
            try {
                $fileType = $this->embedded
                    ? DocumentType::query()->where('community_id', 1)->findOrFail($this->fileTypes[$index])
                    : $type;
                app(DocumentService::class)->upload(auth()->user(), $entity, $fileType, $file, ! $this->multiple, $this->categoryId);
            } catch (ValidationException $exception) {
                if (! $this->embedded) {
                    throw $exception;
                }
                foreach ($exception->errors() as $key => $messages) {
                    $this->addError($key, $file->getClientOriginalName().': '.implode(' ', $messages));
                }
                $failedCount++;

                continue;
            } catch (\Throwable $exception) {
                if (! $this->embedded || $exception instanceof AuthorizationException) {
                    throw $exception;
                }
                report($exception);
                $this->addError("files.{$index}", $file->getClientOriginalName().': No se pudo guardar el archivo. Reintenta; si persiste, contacta a administración.');
                $failedCount++;

                continue;
            }
            $savedCount++;
            $this->resetPage('documents-'.md5($this->entityClass.':'.$this->entityId));
            if ($this->multiple) {
                unset($this->files[$index]);
                unset($this->fileTypes[$index]);
            }
        }
        if ($savedCount > 0) {
            $this->dispatch('participation-documents-updated');
        }
        if ($failedCount > 0) {
            Notification::make()->warning()->title('Carga incompleta')
                ->body("Se guardaron {$savedCount} archivos y quedaron {$failedCount} pendientes. Revisa los errores y vuelve a presionar Subir archivos; los ya guardados no se duplicarán.")
                ->persistent()->send();

            return;
        }
        $this->files = [];
        $this->singleFile = null;
        $this->preview = [];
        $this->resetPage('documents-'.md5($this->entityClass.':'.$this->entityId));
        Notification::make()->title('Documentos guardados')->success()->send();
    }

    public function updatedFiles(): void
    {
        if ($this->embedded) {
            $this->fileTypes = [];
            $this->preview = [];
        }
    }

    public function replace(int $documentId): void
    {
        abort_if($this->readOnly, 403);
        $document = $this->document($documentId);
        Gate::authorize('update', $document);
        $file = FinancialReceipt::previewFile($this->replacement) ?? $this->replacement;
        validator(['replacement' => $file], ['replacement' => ['required', 'file']])->validate();
        app(DocumentService::class)->replace(auth()->user(), $document, $file);
        $this->reset('replacement');
        $this->replacementDocumentId = null;
        $this->preview = [];
        $this->dispatch('participation-documents-updated');
    }

    public function remove(int $documentId): void
    {
        abort_if($this->readOnly, 403);
        $entity = $this->entity();
        $document = $this->document($documentId);
        Gate::authorize('delete', $document);
        app(DocumentService::class)->unlink(auth()->user(), $document, $entity);
        $this->preview = [];
        $this->dispatch('participation-documents-updated');
    }

    public function previewDocument(int $documentId): void
    {
        $document = $this->document($documentId);
        Gate::authorize('view', $document);
        $this->preview = [
            'name' => $document->original_name, 'mime' => $document->mime_type, 'size' => $document->file_size,
            'previewUrl' => route('documents.file', [$document, 'preview']),
            'downloadUrl' => route('documents.file', [$document, 'download']),
        ];
        $this->dispatch('open-modal', id: 'document-preview-'.$this->getId());
    }

    public function previewPending(int $index): void
    {
        $this->entity();
        $this->preview = ExpenseAttachments::temporaryPreview(FinancialReceipt::previewFile($this->files[$index] ?? null));
        $this->dispatch('open-modal', id: 'document-preview-'.$this->getId());
    }

    public function downloadPending(int $index): BinaryFileResponse
    {
        $this->entity();

        return ExpenseAttachments::download(FinancialReceipt::previewFile($this->files[$index] ?? null));
    }

    public function removePending(int $index): void
    {
        abort_if($this->readOnly, 403);
        $this->entity();
        Gate::authorize('create', Document::class);
        unset($this->files[$index], $this->fileTypes[$index]);
        $this->preview = [];
    }

    public function validateRequired(): bool
    {
        $entity = $this->entity();
        $linked = Documentable::query()->where('documentable_type', $entity->getMorphClass())
            ->where('documentable_id', $entity->getKey())->select('document_id');
        $hasVisibleDocument = app(DocumentAuthorizationService::class)
            ->visibleQuery(auth()->user())->whereIn('id', $linked)->exists();
        if (! $this->required || $hasVisibleDocument) {
            $this->resetErrorBag('documents');

            return true;
        }
        $this->addError('documents', 'Se requiere al menos un documento.');

        return false;
    }

    private function entity(): Model
    {
        abort_unless(DocumentService::moduleFor($this->entityClass) === $this->moduleKey, 404);
        $entity = $this->entityClass::query()->findOrFail($this->entityId);
        abort_unless(auth()->user() && app(DocumentAuthorizationService::class)->canAccessEntity(auth()->user(), $entity), 403);

        return $entity;
    }

    private function document(int $id): Document
    {
        $entity = $this->entity();
        $linked = Documentable::query()->where('documentable_type', $entity->getMorphClass())
            ->where('documentable_id', $entity->getKey())->select('document_id');

        $document = Document::query()->whereIn('id', $linked)->find($id);
        abort_unless($document, 404);

        return $document;
    }

    public function render(): View
    {
        $entity = $this->entity();
        $linked = Documentable::query()->where('documentable_type', $entity->getMorphClass())
            ->where('documentable_id', $entity->getKey())->select('document_id');
        $documents = app(DocumentAuthorizationService::class)
            ->visibleQuery(auth()->user())->with('type')->whereIn('id', $linked)
            ->latest()->paginate(10, ['*'], 'documents-'.md5($this->entityClass.':'.$this->entityId));

        if ($this->readOnly) {
            return view($this->embedded ? 'livewire.document-manager-embedded' : 'livewire.document-list', [
                'documents' => $documents,
                'types' => collect(),
            ]);
        }

        $types = DocumentType::query()->where('community_id', 1)->where('is_active', true)
            ->whereHas('modules', fn ($query) => $query->where('module_key', $this->moduleKey))
            ->orderBy('name')->get();

        return view($this->embedded ? 'livewire.document-manager-embedded' : 'livewire.document-manager', ['documents' => $documents, 'types' => $types]);
    }
}
