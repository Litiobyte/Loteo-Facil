<?php

namespace App\Filament\Resources\Propietarios\Pages;

use App\Filament\Resources\Propietarios\PropietarioResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPropietario extends EditRecord
{
    protected static string $resource = PropietarioResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->requiresConfirmation()
                ->modalDescription('Se eliminará el propietario y su historial de destinatarios, aperturas y lecturas de comunicaciones. No elimina al usuario ni los comunicados. Se mantienen las restricciones financieras.'),
        ];
    }
}
