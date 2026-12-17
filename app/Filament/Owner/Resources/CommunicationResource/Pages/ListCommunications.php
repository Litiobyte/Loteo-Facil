<?php

namespace App\Filament\Owner\Resources\CommunicationResource\Pages;

use App\Filament\Owner\Resources\CommunicationResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;

class ListCommunications extends ListRecords
{
    protected static string $resource = CommunicationResource::class;

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'owner-page-inset'];
    }

    public function getHeader(): ?View
    {
        return view('filament.owner.pages.partials.content-heading', [
            'title' => $this->getHeading(),
            'subtitle' => $this->getSubheading(),
            'icon' => CommunicationResource::getNavigationIcon(),
        ]);
    }
}
