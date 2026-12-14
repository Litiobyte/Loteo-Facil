<?php

namespace App\Filament\Resources\Propietarios\Pages;

use App\Filament\Resources\Propietarios\PropietarioResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListPropietarios extends ListRecords
{
    protected static string $resource = PropietarioResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('export_csv')
                ->label('Exportar CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless(PropietarioResource::canViewAny(), 403);

        $query = $this->getFilteredSortedTableQuery()->with(['region', 'comuna']);

        return PropietarioResource::exportPropietariosCsv($query);
    }
}
