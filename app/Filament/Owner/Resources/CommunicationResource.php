<?php

namespace App\Filament\Owner\Resources;

use App\Domain\Communications\Services\CommunicationService;
use App\Filament\Owner\Resources\CommunicationResource\Pages\ListCommunications;
use App\Models\CommunicationRecipient;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CommunicationResource extends Resource
{
    protected static ?string $model = CommunicationRecipient::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $pluralModelLabel = 'Mis comunicados';

    protected static ?string $modelLabel = 'Comunicado';

    protected static string|UnitEnum|null $navigationGroup = 'Comunicaciones';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasRole('propietario') && auth()->user()?->propietario !== null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('propietario_id', auth()->user()?->propietario?->id ?? 0)
            ->whereHas('communication', fn (Builder $query): Builder => $query->where('status', 'published'))
            ->with('communication')
            ->withExists(['reads as read_by_me' => fn (Builder $query): Builder => $query->where('user_id', auth()->id())]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('communication.subject')->label('Asunto')->searchable()->wrap(),
            TextColumn::make('communication.published_at')->label('Publicado')->dateTime('d/m/Y H:i')->sortable(),
            IconColumn::make('read_by_me')->label('Leído en portal')->boolean(),
        ])->recordActions([
            Action::make('read')->label('Leer')->modalSubmitActionLabel('Marcar como leído')
                ->modalHeading(fn (CommunicationRecipient $record): string => $record->communication->subject)
                ->modalContent(fn (CommunicationRecipient $record) => view('filament.communications.message', ['recipient' => $record]))
                ->action(fn (CommunicationRecipient $record) => app(CommunicationService::class)->markRead($record, auth()->user())),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCommunications::route('/')];
    }
}
