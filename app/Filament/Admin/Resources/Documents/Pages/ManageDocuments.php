<?php

namespace App\Filament\Admin\Resources\Documents\Pages;

use App\Filament\Admin\Resources\Documents\DocumentResource;
use App\Models\CommunitySetting;
use App\Models\Document;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Livewire\Attributes\On;

class ManageDocuments extends ManageRecords
{
    protected static string $resource = DocumentResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return DocumentResource::canAccess();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('community')->label('Subir nuevos archivos')
                ->authorize(fn (): bool => auth()->user()->can('create', Document::class))
                ->modalHeading('Subir nuevos archivos')
                ->modalCancelActionLabel('Cerrar')
                ->modalSubmitAction(false)
                ->modalContent(fn () => view('filament.documents.community-upload', [
                    'community' => CommunitySetting::current(),
                    'categoryId' => $this->getTableFilterState('document_category_id')['value'] ?? null,
                ])),
        ];
    }

    #[On('participation-documents-updated')]
    public function refreshDocuments(): void
    {
        $this->resetTable();
    }
}
