<?php

namespace App\Filament\Concerns;

use App\Domain\Documents\Services\DocumentService;
use App\Livewire\DocumentManager;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Schema;

trait HasDocumentManager
{
    public function content(Schema $schema): Schema
    {
        $schema = parent::content($schema)->columns(['default' => 1]);

        if (! $this->shouldAppendDocumentManager()) {
            return $schema;
        }

        return $schema->components([
            ...$schema->getComponents(),
            $this->documentManagerComponent(),
        ]);
    }

    protected function documentManagerComponent(): Livewire
    {
        return Livewire::make(DocumentManager::class, fn (): array => [
            'entity' => $this->getRecord(),
            'moduleKey' => DocumentService::moduleFor($this->getRecord()::class),
            'required' => false,
            'readOnly' => $this->isDocumentManagerReadOnly(),
        ])->columnSpanFull();
    }

    protected function shouldAppendDocumentManager(): bool
    {
        return true;
    }

    protected function isDocumentManagerReadOnly(): bool
    {
        return false;
    }
}
