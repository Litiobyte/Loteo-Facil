<?php

namespace App\Filament\Admin\Resources\CommunicationResource\RelationManagers;

use App\Support\AdminTableColumns;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class RecipientsRelationManager extends RelationManager
{
    protected static string $relationship = 'recipients';

    protected static ?string $title = 'Destinatarios y aperturas detectadas (no acredita lectura)';

    public function table(Table $table): Table
    {
        return $table->columns(AdminTableColumns::contentSized([
            TextColumn::make('propietario.nombre')->label('Propietario')->searchable(),
            TextColumn::make('email')->label('Correo utilizado')->searchable()->wrap(),
            TextColumn::make('status')->label('Estado de envío')->badge()->sortable(),
            TextColumn::make('sent_at')->label('Aceptado por proveedor')->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('first_opened_at')->label('Primera apertura detectada')->dateTime('d/m/Y H:i')->sortable(),
            TextColumn::make('last_opened_at')->label('Última apertura detectada')->dateTime('d/m/Y H:i')->toggleable(),
            TextColumn::make('open_count')->label('Solicitudes de imagen')->sortable(),
            TextColumn::make('error')->label('Detalle')->wrap()->toggleable(),
        ]))->filters([
            SelectFilter::make('status')->label('Estado')->options([
                'pending' => 'Pendiente', 'sent' => 'Aceptado', 'failed' => 'Fallido',
                'skipped' => 'Omitido', 'uncertain' => 'Incierto',
            ]),
        ]);
    }
}
