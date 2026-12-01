<?php

namespace App\Filament\Admin\Resources\CollectionResource\Pages;

use App\Filament\Admin\Resources\CollectionResource;
use App\Filament\Admin\Widgets\CollectionsOverview;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCollections extends ListRecords
{
    protected static string $resource = CollectionResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [CollectionsOverview::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
