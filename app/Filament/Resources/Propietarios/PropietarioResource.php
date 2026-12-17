<?php

namespace App\Filament\Resources\Propietarios;

use App\Domain\Owners\Enums\PropietarioStatus;
use App\Domain\Owners\Services\PropietarioEligibleUserService;
use App\Filament\Resources\Propietarios\Pages\CreatePropietario;
use App\Filament\Resources\Propietarios\Pages\EditPropietario;
use App\Filament\Resources\Propietarios\Pages\ListPropietarios;
use App\Filament\Resources\Propietarios\RelationManagers\AssociatedUsersRelationManager;
use App\Filament\Resources\Propietarios\RelationManagers\LotesRelationManager;
use App\Filament\Resources\Propietarios\RelationManagers\ShareContributionsRelationManager;
use App\Filament\Resources\Propietarios\RelationManagers\ShareHoldingsRelationManager;
use App\Models\CommunitySetting;
use App\Models\Comuna;
use App\Models\Propietario;
use App\Models\Region;
use App\Models\ShareHolding;
use App\Models\User;
use App\Rules\ValidChileanRut;
use App\Support\AdminTableColumns;
use App\Support\ChileanNumber;
use App\Support\ChileanRut;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PropietarioResource extends Resource
{
    protected static ?string $model = Propietario::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Propietarios';

    protected static ?string $modelLabel = 'Propietario';

    protected static ?string $pluralModelLabel = 'Propietarios';

    public static function form(Schema $schema): Schema
    {
        $eligibleUserService = app(PropietarioEligibleUserService::class);

        $fields = [
            Select::make('user_id')
                ->label('Usuario propietario')
                ->relationship(
                    name: 'user',
                    titleAttribute: 'name',
                    modifyQueryUsing: fn (Builder $query, ?Propietario $record = null): Builder => $eligibleUserService->eligibleUsersForFormQuery($query, $record)
                )
                ->getOptionLabelFromRecordUsing(fn (User $record): string => "{$record->name} ({$record->email})")
                ->searchable(['name', 'email'])
                ->preload()
                ->required()
                ->validationMessages([
                    'required' => 'Debes seleccionar un usuario con rol propietario.',
                ])
                ->disabledOn('edit')
                ->dehydrated(fn (string $operation): bool => $operation === 'create'),
            TextInput::make('nombre')
                ->label('Nombre')
                ->required()
                ->maxLength(255),
            TextInput::make('apellido')
                ->label('Apellido')
                ->required()
                ->maxLength(255),
            TextInput::make('rut')
                ->label('RUT')
                ->required()
                ->maxLength(20)
                ->formatStateUsing(fn (?string $state): ?string => ChileanRut::normalize($state))
                ->dehydrateStateUsing(fn (?string $state): ?string => ChileanRut::normalize($state))
                ->rule(new ValidChileanRut)
                ->unique(ignoreRecord: true)
                ->disabled(fn (?Propietario $record): bool => $record !== null && ! Filament::auth()->user()?->hasRole('super_admin'))
                ->dehydrated(fn (?Propietario $record): bool => $record === null || (bool) Filament::auth()->user()?->hasRole('super_admin')),
            TextInput::make('telefono')
                ->label('Telefono')
                ->tel()
                ->maxLength(16)
                ->rule('regex:'.Propietario::PHONE_PATTERN)
                ->helperText('Hasta 15 dígitos, con + inicial opcional.'),
            TextInput::make('direccion')
                ->label('Direccion')
                ->maxLength(255),
            Select::make('region_id')
                ->label('Region')
                ->options(fn (): array => Region::query()->orderBy('nombre')->pluck('nombre', 'id')->all())
                ->searchable()
                ->preload()
                ->live()
                ->required(),
            Select::make('comuna_id')
                ->label('Comuna')
                ->options(function (callable $get): array {
                    $regionId = $get('region_id');

                    if (! $regionId) {
                        return [];
                    }

                    return Comuna::query()
                        ->where('region_id', $regionId)
                        ->orderBy('nombre')
                        ->pluck('nombre', 'id')
                        ->all();
                })
                ->searchable()
                ->preload()
                ->required(),
            TextInput::make('nacionalidad')
                ->label('Nacionalidad')
                ->maxLength(120),
            TextInput::make('profesion')
                ->label('Profesion')
                ->maxLength(120),
            Select::make('estado_civil')
                ->label('Estado civil')
                ->options(static::maritalStatusOptions())
                ->required(),
            TextInput::make('email')
                ->label('Correo electrónico')
                ->email()
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),
            Select::make('status')
                ->label('Estado del socio')
                ->native(false)
                ->required()
                ->default(PropietarioStatus::Active->value)
                ->options([
                    PropietarioStatus::Active->value => PropietarioStatus::Active->getLabel(),
                    PropietarioStatus::Inactive->value => PropietarioStatus::Inactive->getLabel(),
                ])
                ->helperText('Un socio inactivo no recibe nuevos cargos por distribución.'),
        ];

        if ($schema->getOperation() !== 'edit') {
            return $schema->components($fields);
        }

        $fields = collect($fields)->keyBy(fn ($field): string => $field->getName());

        return $schema->columns(1)->components([
            Section::make('Identificación')->contained(false)->compact()->columns(2)->schema(
                $fields->only(['nombre', 'apellido', 'rut', 'nacionalidad', 'estado_civil', 'profesion'])->values()->all()
            ),
            Section::make('Contacto y domicilio')->contained(false)->compact()->columns(2)->schema([
                $fields['email'],
                $fields['telefono'],
                $fields['direccion']->columnSpanFull(),
                $fields['region_id'],
                $fields['comuna_id'],
            ]),
            Section::make('Acceso a la plataforma')->contained(false)->compact()->columns(2)->schema([
                $fields['user_id'],
                $fields['status'],
            ]),
        ]);
    }

    /** @return array<string, string> */
    public static function maritalStatusOptions(): array
    {
        return [
            'Soltero' => 'Soltero',
            'Casado' => 'Casado',
            'Divorciado' => 'Divorciado',
            'Viudo' => 'Viudo',
            'Union civil' => 'Union civil',
        ];
    }

    public static function eligibleUsersQuery(Builder $query): Builder
    {
        return app(PropietarioEligibleUserService::class)->eligibleUsersQuery($query);
    }

    public static function eligibleUsersForFormQuery(Builder $query, ?Propietario $record = null): Builder
    {
        return app(PropietarioEligibleUserService::class)->eligibleUsersForFormQuery($query, $record);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(AdminTableColumns::contentSized([
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->sortable()
                    ->toggleable()
                    ->formatStateUsing(fn (PropietarioStatus|string $state): string => ($state instanceof PropietarioStatus ? $state : PropietarioStatus::from($state))->getLabel())
                    ->color(fn (PropietarioStatus|string $state): string => ($state instanceof PropietarioStatus ? $state : PropietarioStatus::from($state)) === PropietarioStatus::Active ? 'success' : 'gray'),
                TextColumn::make('share_quantity')->label('Acciones vigentes')
                    ->toggleable()
                    ->visible(fn (): bool => CommunitySetting::current()->usesShares())
                    ->state(fn (Propietario $record): string => $record->shareTotals()['quantity'])
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(
                        ShareHolding::query()
                            ->selectRaw('COALESCE(SUM(quantity), 0)')
                            ->whereColumn('share_holdings.propietario_id', 'propietarios.id')
                            ->where('status', 'active'),
                        $direction,
                    )),
                TextColumn::make('share_area')->label('Superficie equivalente (ha)')
                    ->toggleable()
                    ->visible(fn (): bool => CommunitySetting::current()->usesShares())
                    ->state(fn (Propietario $record): string => $record->shareTotals()['square_meters'])
                    ->formatStateUsing(fn (mixed $state): ?string => ChileanNumber::formatHectares($state))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(
                        ShareHolding::query()
                            ->selectRaw('COALESCE(SUM(quantity * square_meters_per_share), 0)')
                            ->whereColumn('share_holdings.propietario_id', 'propietarios.id')
                            ->where('status', 'active'),
                        $direction,
                    )),
                TextColumn::make('nombre_completo')
                    ->label('Nombre')
                    ->sortable(['nombre', 'apellido'])
                    ->searchable(['nombre', 'apellido'])
                    ->toggleable(),
                TextColumn::make('rut')
                    ->label('RUT')
                    ->sortable()
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('email')
                    ->label('Correo electrónico')
                    ->sortable()
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('lotes_asignados_count')
                    ->toggleable()
                    ->visible(fn (): bool => CommunitySetting::current()->usesLots())
                    ->label('N lotes asignados')
                    ->badge()
                    ->sortable(),
                TextColumn::make('lotes_activos_m2_sum')
                    ->toggleable()
                    ->visible(fn (): bool => CommunitySetting::current()->usesLots())
                    ->label('Hectareas totales')
                    ->formatStateUsing(fn ($state): string => number_format(((float) ($state ?? 0)) / 10000, 2, ',', '.').' ha')
                    ->sortable(),
            ]))
            ->filters([
                SelectFilter::make('status')
                    ->label('Estado')
                    ->multiple()
                    ->options([
                        PropietarioStatus::Active->value => PropietarioStatus::Active->getLabel(),
                        PropietarioStatus::Inactive->value => PropietarioStatus::Inactive->getLabel(),
                    ]),
                SelectFilter::make('region')
                    ->label('Region')
                    ->relationship('region', 'nombre')
                    ->searchable()
                    ->preload(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->requiresConfirmation()
                    ->modalHeading('Eliminar propietario')
                    ->modalDescription('Se eliminará el propietario y su historial de destinatarios, aperturas y lecturas de comunicaciones. No elimina al usuario ni los comunicados de otros propietarios. Se mantienen las restricciones financieras.'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->requiresConfirmation()
                        ->modalDescription('Se eliminarán los propietarios seleccionados y sus destinatarios, aperturas y lecturas de comunicaciones. No elimina a sus usuarios ni los comunicados. Se mantienen las restricciones financieras.'),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['user', 'shareHoldings', 'shareContributions'])
            ->withCount([
                'lotesActivos as lotes_asignados_count' => fn (Builder $query): Builder => $query
                    ->whereIn('estado', ['reservado', 'vendido']),
            ])
            ->withSum([
                'lotesActivos as lotes_activos_m2_sum' => fn (Builder $query): Builder => $query
                    ->whereIn('estado', ['reservado', 'vendido']),
            ], 'metros_cuadrados');
    }

    public static function exportPropietariosCsv(Builder $query): StreamedResponse
    {
        $fileName = sprintf('propietarios-%s.csv', now()->format('Ymd-His'));
        $usesShares = CommunitySetting::current()->usesShares();
        $usesLots = CommunitySetting::current()->usesLots();

        return response()->streamDownload(function () use ($query, $usesShares, $usesLots): void {
            $handle = fopen('php://output', 'w');

            if (! $handle) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");

            $headers = [
                'ID', 'Estado', 'Nombre', 'Apellido', 'RUT', 'Correo electrónico', 'Telefono',
                'Direccion', 'Region', 'Comuna', 'Nacionalidad', 'Profesion', 'Estado civil',
            ];
            if ($usesShares) {
                $headers[] = 'Acciones vigentes';
                $headers[] = 'Superficie equivalente (ha)';
            }
            if ($usesLots) {
                $headers[] = 'N lotes asignados';
                $headers[] = 'Hectareas totales';
            }
            fputcsv($handle, $headers, ';', '"', '');

            foreach ($query->lazy(200) as $propietario) {
                if (! $propietario instanceof Propietario) {
                    continue;
                }

                $row = [
                    $propietario->id,
                    ($propietario->status instanceof PropietarioStatus ? $propietario->status : PropietarioStatus::from($propietario->status))->getLabel(),
                    $propietario->nombre,
                    $propietario->apellido,
                    $propietario->rut,
                    $propietario->email,
                    $propietario->telefono ?? '',
                    $propietario->direccion ?? '',
                    $propietario->region?->nombre ?? '',
                    $propietario->comuna?->nombre ?? '',
                    $propietario->nacionalidad ?? '',
                    $propietario->profesion ?? '',
                    $propietario->estado_civil ?? '',
                ];
                if ($usesShares) {
                    $totals = $propietario->shareTotals();
                    $row[] = $totals['quantity'];
                    $row[] = ChileanNumber::formatHectares($totals['square_meters']);
                }
                if ($usesLots) {
                    $row[] = $propietario->lotes_asignados_count ?? 0;
                    $row[] = number_format(((float) ($propietario->lotes_activos_m2_sum ?? 0)) / 10000, 2, ',', '.');
                }
                $row = array_map(
                    fn (mixed $value): mixed => is_string($value) && preg_match('/^[\s]*[=+\-@]/u', $value) ? "'".$value : $value,
                    $row,
                );
                fputcsv($handle, $row, ';', '"', '');
            }

            fclose($handle);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public static function getRelations(): array
    {
        return [
            LotesRelationManager::class,
            ShareHoldingsRelationManager::class,
            ShareContributionsRelationManager::class,
            AssociatedUsersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPropietarios::route('/'),
            'create' => CreatePropietario::route('/create'),
            'edit' => EditPropietario::route('/{record}/edit'),
        ];
    }
}
