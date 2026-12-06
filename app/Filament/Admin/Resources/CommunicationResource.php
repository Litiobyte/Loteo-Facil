<?php

namespace App\Filament\Admin\Resources;

use App\Domain\Communications\Services\CommunicationService;
use App\Filament\Admin\Resources\CommunicationResource\Pages\ManageCommunications;
use App\Filament\Admin\Resources\CommunicationResource\Pages\ViewCommunication;
use App\Filament\Admin\Resources\CommunicationResource\RelationManagers\RecipientsRelationManager;
use App\Models\Communication;
use App\Models\Propietario;
use App\Support\AdminTableColumns;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CommunicationResource extends Resource
{
    protected static ?string $model = Communication::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $modelLabel = 'Comunicación';

    protected static ?string $pluralModelLabel = 'Comunicaciones';

    protected static string|UnitEnum|null $navigationGroup = 'Comunicaciones';

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'super_admin']) ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess() && $record->status === 'draft';
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('kind')->label('Tipo')->options([
                'announcement' => 'Comunicado',
                'payment_reminder' => 'Recordatorio de cobranza',
            ])->default('announcement')->required(),
            TextInput::make('subject')->label('Asunto')->required()->maxLength(200),
            MarkdownEditor::make('body')->label('Contenido')->required()->maxLength(20000)
                ->fileAttachments(false)
                ->helperText('En cobranza se agregará el saldo actualizado al enviar. Las aperturas de email son indicativas, no constancia de lectura.')
                ->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('subject')->label('Asunto'),
            TextEntry::make('status')->label('Estado'),
            TextEntry::make('published_at')->label('Publicado')->dateTime('d/m/Y H:i'),
            TextEntry::make('body')->label('Contenido')->markdown()->columnSpanFull(),
        ]);
    }

    /** @return list<int> */
    public static function selectedOwnerIds(array $data): array
    {
        return ($data['all_owners'] ?? false)
            ? Propietario::query()->orderBy('id')->pluck('id')->all()
            : array_map('intval', $data['owner_ids'] ?? []);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->withCount('recipients')
                ->withCount(['recipients as detected_opens_count' => fn (Builder $query): Builder => $query->whereNotNull('first_opened_at')]))
            ->defaultSort('created_at', 'desc')
            ->columns(AdminTableColumns::contentSized([
                TextColumn::make('subject')->label('Asunto')->searchable()->sortable()->wrap(),
                TextColumn::make('kind')->label('Tipo')->toggleable()->formatStateUsing(fn (string $state): string => $state === 'payment_reminder' ? 'Cobranza' : 'Comunicado'),
                TextColumn::make('status')->label('Estado')->badge()->sortable(),
                TextColumn::make('recipients_count')->label('Destinatarios')->sortable(),
                TextColumn::make('detected_opens_count')->label('Aperturas detectadas')->sortable(),
                TextColumn::make('published_at')->label('Publicado')->dateTime('d/m/Y H:i')->sortable(),
            ]))
            ->filters([
                SelectFilter::make('status')->label('Estado')->options(['draft' => 'Borrador', 'published' => 'Publicado']),
                SelectFilter::make('kind')->label('Tipo')->options(['announcement' => 'Comunicado', 'payment_reminder' => 'Cobranza']),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->visible(fn (Communication $record): bool => static::canEdit($record)),
                Action::make('publish')->label('Revisar y enviar')->icon('heroicon-o-paper-airplane')
                    ->visible(fn (Communication $record): bool => $record->status === 'draft')
                    ->steps([
                        Step::make('Destinatarios')->schema([
                            Toggle::make('all_owners')->label('Todos los propietarios')->default(false)->live(),
                            Select::make('owner_ids')->label('Propietarios')->multiple()->searchable()
                                ->getSearchResultsUsing(fn (string $search): array => Propietario::query()
                                    ->where(fn (Builder $query): Builder => $query->where('nombre', 'like', "%{$search}%")->orWhere('apellido', 'like', "%{$search}%"))
                                    ->limit(50)->get()->mapWithKeys(fn (Propietario $owner): array => [$owner->id => $owner->nombre_completo])->all())
                                ->getOptionLabelsUsing(fn (array $values): array => Propietario::query()->whereKey($values)->get()
                                    ->mapWithKeys(fn (Propietario $owner): array => [$owner->id => $owner->nombre_completo])->all())
                                ->required(fn (Get $get): bool => ! $get('all_owners'))
                                ->hidden(fn (Get $get): bool => (bool) $get('all_owners')),
                        ]),
                        Step::make('Revisión y confirmación')->schema([
                            View::make('filament.communications.preview')->viewData(fn (Get $get, Communication $record): array => [
                                'communication' => $record,
                                'rows' => app(CommunicationService::class)->preview(static::selectedOwnerIds([
                                    'all_owners' => $get('all_owners'), 'owner_ids' => $get('owner_ids'),
                                ]), $record->kind),
                            ]),
                        ]),
                    ])
                    ->modalSubmitActionLabel('Confirmar publicación y envío')
                    ->action(function (Communication $record, array $data): void {
                        abort_unless(static::canAccess(), 403);
                        app(CommunicationService::class)->publish($record, static::selectedOwnerIds($data), auth()->user());
                        Notification::make()->success()->title('Comunicación publicada; correos en cola')->send();
                    }),
                Action::make('retry_failed')->label('Recuperar pendientes y fallidos')->requiresConfirmation()
                    ->modalDescription('Recupera pendientes y fallos seguros. Los envíos inciertos requieren revisión para evitar duplicados.')
                    ->visible(fn (Communication $record): bool => $record->status === 'published')
                    ->action(function (Communication $record): void {
                        abort_unless(static::canAccess(), 403);
                        app(CommunicationService::class)->retryFailed($record, auth()->user());
                        Notification::make()->success()->title('Reintentos en cola')->send();
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [RecipientsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCommunications::route('/'),
            'view' => ViewCommunication::route('/{record}'),
        ];
    }
}
