<?php

namespace App\Filament\Forms;

use App\Domain\Documents\Services\DocumentService;
use App\Models\Document;
use App\Models\DocumentType;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExpenseAttachments
{
    /** @return array<int, mixed> */
    public static function fields(): array
    {
        return [
            FileUpload::make('incomingAttachments')
                ->label('Adjuntar archivos')
                ->multiple()
                ->disk('local')
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(10240)
                ->maxFiles(20)
                ->storeFiles(false)
                ->preventFilePathTampering()
                ->previewable(false)
                ->helperText('Selecciona el tipo de cada archivo y guarda el gasto para adjuntarlos.')
                ->dehydrated(false)
                ->live()
                ->afterStateUpdated(function (FileUpload $component, Get $get, Set $set, mixed $state): void {
                    $rows = $get('attachments') ?? [];
                    foreach (self::stagedFiles($state, 'data.incomingAttachments') as $file) {
                        $alreadyStaged = collect($rows)->contains(fn (array $row): bool => FinancialReceipt::previewFile($row['file'] ?? null)?->getFilename() === $file->getFilename());
                        if (! $alreadyStaged) {
                            $rows[(string) Str::uuid()] = ['file' => [(string) Str::uuid() => $file], 'document_type_id' => null];
                        }
                    }
                    $set('attachments', $rows);
                    $component->state([]);
                }),
            View::make('filament.documents.attachments-heading'),
            View::make('filament.documents.pending-errors'),
            Repeater::make('attachments')
                ->label('Archivos adjuntos')
                ->hiddenLabel()
                ->defaultItems(0)
                ->mutateDehydratedStateUsing(fn (?array $state): array => $state ?? [])
                ->maxItems(20)
                ->addable(false)
                ->reorderable(false)
                ->table([
                    TableColumn::make('Tipo de documento')->markAsRequired()->width('12rem'),
                    TableColumn::make('Archivo'),
                    TableColumn::make('Acciones')->width('5rem'),
                ])
                ->compact()
                ->extraAttributes(['class' => 'expense-attachment-table'])
                ->deleteAction(fn (Action $action): Action => $action->requiresConfirmation()->modalHeading('¿Eliminar este archivo de la lista?'))
                ->schema([
                    Select::make('document_type_id')
                        ->label('Tipo de documento')
                        ->options(fn (): array => self::types())
                        ->required()
                        ->validationMessages([
                            'required' => 'Selecciona un tipo de documento para cada archivo.',
                            'in' => 'El tipo seleccionado no está disponible.',
                        ])
                        ->rules(fn (): array => [Rule::in(array_keys(self::types()))]),
                    Group::make([
                        View::make('filament.documents.pending-file')
                            ->visible(fn (Get $get): bool => FinancialReceipt::previewFile($get('file')) !== null)
                            ->viewData(fn (Get $get): array => ['file' => FinancialReceipt::previewFile($get('file'))]),
                        FileUpload::make('file')
                            ->label('Archivo')
                            ->required()
                            ->disk('local')
                            ->visibility('private')
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                            ->maxSize(10240)
                            ->storeFiles(false)
                            ->preventFilePathTampering()
                            ->previewable(false)
                            ->hidden(fn (Get $get): bool => FinancialReceipt::previewFile($get('file')) !== null)
                            ->dehydratedWhenHidden()
                            ->live(),
                    ]),
                    Actions::make([
                        Action::make('previewAttachment')
                            ->label('Visualizar')
                            ->icon('heroicon-o-eye')
                            ->iconButton()
                            ->tooltip('Visualizar')
                            ->visible(fn (Get $get): bool => FinancialReceipt::previewFile($get('file')) !== null)
                            ->authorize(fn (): bool => Gate::allows('create', Document::class))
                            ->modalHeading('Vista previa del documento')
                            ->modalContent(fn (Get $get): \Illuminate\Contracts\View\View => view('filament.documents.file-preview', [
                                'preview' => self::temporaryPreview(FinancialReceipt::previewFile($get('file'))),
                            ]))
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Cerrar'),
                        Action::make('downloadAttachment')
                            ->label('Descargar')
                            ->icon('heroicon-o-arrow-down-tray')
                            ->iconButton()
                            ->tooltip('Descargar')
                            ->visible(fn (Get $get): bool => FinancialReceipt::previewFile($get('file')) !== null)
                            ->authorize(fn (): bool => Gate::allows('create', Document::class))
                            ->action(fn (Get $get): BinaryFileResponse => self::download(FinancialReceipt::previewFile($get('file')))),
                    ])->key('attachmentActions'),
                ]),
        ];
    }

    /** @return array<int, TemporaryUploadedFile> */
    public static function stagedFiles(mixed $state, string $errorKey): array
    {
        $files = [];
        foreach (is_array($state) ? $state : [$state] as $file) {
            if ($file === null) {
                continue;
            }
            if (is_string($file) && str_starts_with($file, 'livewire-file:')) {
                $filename = substr($file, strlen('livewire-file:'));
                if ($filename !== basename($filename) || str_contains($filename, '..') || str_contains($filename, '\\')) {
                    throw ValidationException::withMessages([$errorKey => 'Referencia de archivo temporal inválida. Selecciona el archivo nuevamente.']);
                }
                $file = TemporaryUploadedFile::unserializeFromLivewireRequest($file);
            }
            if (! $file instanceof TemporaryUploadedFile || ! $file->exists()) {
                throw ValidationException::withMessages([$errorKey => 'No se pudo recuperar el archivo temporal. Selecciona el archivo nuevamente.']);
            }
            $files[$file->getFilename()] = $file;
        }

        return array_values($files);
    }

    /** @return array<int, string> */
    public static function types(): array
    {
        return DocumentType::query()->where('community_id', 1)->where('is_active', true)
            ->whereHas('modules', fn ($query) => $query->where('module_key', 'finanzas'))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array{name: string, mime: string, size: int, previewUrl: string, downloadUrl: null} */
    public static function temporaryPreview(?TemporaryUploadedFile $file): array
    {
        Gate::authorize('create', Document::class);
        abort_unless($file, 404);

        return [
            'name' => $file->getClientOriginalName(),
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'previewUrl' => URL::temporarySignedRoute('financial-receipts.preview', now()->addMinutes(15), [
                'filename' => $file->getFilename(), 'user' => auth()->id(),
            ]),
            'downloadUrl' => null,
        ];
    }

    public static function download(?TemporaryUploadedFile $file): BinaryFileResponse
    {
        Gate::authorize('create', Document::class);
        abort_unless($file, 404);

        return response()->download($file->getRealPath(), $file->getClientOriginalName(), [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param array<int|string, array{file: mixed, document_type_id: int|string}> $attachments */
    public static function attach(Model $record, array $attachments, mixed $legacyReceipt = null): void
    {
        $seen = [];
        $legacy = FinancialReceipt::previewFile($legacyReceipt);
        if ($legacy) {
            $seen[] = $legacy->getFilename();
        }
        $failed = [];
        foreach ($attachments as $attachment) {
            $file = FinancialReceipt::previewFile($attachment['file'] ?? null);
            if (! $file || in_array($file->getFilename(), $seen, true)) {
                continue;
            }
            $seen[] = $file->getFilename();
            try {
                app(DocumentService::class)->upload(
                    auth()->user(), $record, DocumentType::query()->findOrFail($attachment['document_type_id']), $file,
                );
            } catch (\Throwable $exception) {
                report($exception);
                $failed[] = $file->getClientOriginalName();
            }
        }
        if ($failed) {
            Notification::make()->warning()->title('Gasto guardado; documentos pendientes')
                ->body('No repita la creación del gasto. Adjunte desde editar los archivos pendientes: '.implode(', ', $failed))
                ->persistent()->send();
        }
    }
}
