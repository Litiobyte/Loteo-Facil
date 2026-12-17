<?php

namespace App\Filament\Owner\Resources\Collections\Pages;

use App\Filament\Owner\Resources\Collections\MyCollectionsResource;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ViewCollection extends ViewRecord
{
    protected static string $resource = MyCollectionsResource::class;

    protected string $view = 'filament.owner.pages.mis-pagos-view';

    protected function getViewData(): array
    {
        return [
            'payment' => $this->getRecord(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            MyCollectionsResource::deletePaymentAction()
                ->successRedirectUrl(MyCollectionsResource::getUrl('index')),
        ];
    }

    public static function buildInfolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Información del pago')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('id')->label('ID')->formatStateUsing(fn (mixed $state): string => '#'.str_pad((string) $state, 3, '0', STR_PAD_LEFT)),
                        TextEntry::make('collection_date')->label('Fecha pago')->date('d/m/Y'),
                        TextEntry::make('collection_method')->label('Método de pago')->badge()->formatStateUsing(fn ($state): string => MyCollectionsResource::paymentMethodLabel($state)),
                        TextEntry::make('reference')->label('Referencia')->placeholder('-'),
                        TextEntry::make('amount')->label('Monto total')->money('CLP', locale: 'es_CL'),
                        TextEntry::make('confirmation_status')->label('Estado')->badge()->formatStateUsing(fn ($state): string => MyCollectionsResource::confirmationLabel($state))->color(fn ($state): string => MyCollectionsResource::confirmationColor($state)),
                        TextEntry::make('rejection_reason')->label('Motivo de rechazo')->placeholder('-')->columnSpanFull(),
                        TextEntry::make('notes')->label('Notas')->columnSpanFull()->placeholder('-'),
                    ]),
            ]);
    }
}
