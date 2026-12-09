<?php

namespace App\Filament\Forms;

use App\Domain\Documents\Services\DocumentService;
use App\Models\DocumentType;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class FinancialReceipt
{
    public static function fields(bool $required = false): array
    {
        return [
            FileUpload::make('receipt')
                ->label($required ? 'Comprobante' : 'Comprobante (opcional)')
                ->required($required)
                ->disk('local')
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(10240)
                ->storeFiles(false)
                ->preventFilePathTampering()
                ->previewable()
                ->imagePreviewHeight('112')
                ->openable(false)
                ->downloadable(false)
                ->live(),
            Select::make('document_type_id')
                ->label('Tipo de comprobante')
                ->options(fn (): array => DocumentType::query()->where('community_id', 1)->where('is_active', true)
                    ->whereHas('modules', fn (Builder $query) => $query->where('module_key', 'finanzas'))
                    ->orderBy('name')->pluck('name', 'id')->all())
                ->required(fn (Get $get): bool => $required || filled($get('receipt')))
                ->helperText($required ? 'Obligatorio para respaldar el pago.' : 'Seleccione un tipo para guardar el archivo en Documentos.'),
            Placeholder::make('receipt_preview')
                ->label('Vista previa')
                ->content(fn (Get $get): View => view('filament.forms.financial-receipt-preview', [
                    'file' => self::previewFile($get('receipt')),
                ]))
                ->visible(fn (Get $get): bool => self::previewFile($get('receipt')) !== null)
                ->dehydrated(false),
        ];
    }

    public static function previewFile(mixed $state): ?TemporaryUploadedFile
    {
        if ($state instanceof TemporaryUploadedFile) {
            return $state;
        }

        if (is_array($state)) {
            foreach ($state as $file) {
                if ($file instanceof TemporaryUploadedFile) {
                    return $file;
                }
            }
        }

        return null;
    }

    public static function take(array &$data): array
    {
        $receipt = [
            'receipt' => $data['receipt'] ?? null,
            'document_type_id' => $data['document_type_id'] ?? null,
        ];
        unset($data['receipt'], $data['document_type_id']);

        return $receipt;
    }

    public static function attach(Model $record, array $data): bool
    {
        if (blank($data['receipt'] ?? null)) {
            return true;
        }

        try {
            app(DocumentService::class)->upload(
                auth()->user(),
                $record,
                DocumentType::query()->findOrFail($data['document_type_id']),
                $data['receipt'],
            );

            return true;
        } catch (\Throwable $exception) {
            report($exception);
            Notification::make()
                ->warning()
                ->title('Registro guardado; comprobante pendiente')
                ->body('El registro quedó guardado. Adjunte el comprobante desde su vista de detalle; no repita la operación.')
                ->persistent()
                ->send();

            return false;
        }
    }
}
