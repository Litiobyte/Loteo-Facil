<?php

namespace App\Filament\Admin\Resources\CommunicationResource\Pages;

use App\Filament\Admin\Resources\CommunicationResource;
use App\Models\Communication;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCommunications extends ManageRecords
{
    protected static string $resource = CommunicationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nuevo borrador')
                ->using(function (array $data): Communication {
                    abort_unless(CommunicationResource::canCreate(), 403);

                    return Communication::query()->create([
                        'kind' => $data['kind'], 'subject' => $data['subject'], 'body' => $data['body'],
                        'status' => 'draft', 'created_by' => auth()->id(),
                    ]);
                }),
        ];
    }
}
