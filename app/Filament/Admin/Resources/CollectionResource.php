<?php

namespace App\Filament\Admin\Resources;

use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionMethod;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Domain\Collections\Services\BulkCollectionApplicationService;
use App\Domain\Collections\Services\CollectionApplicationService;
use App\Domain\Documents\Services\DocumentService;
use App\Domain\Statements\Services\AdminOwnerStatementService;
use App\Filament\Admin\Resources\CollectionResource\Pages\CreateCollection;
use App\Filament\Admin\Resources\CollectionResource\Pages\EditCollection;
use App\Filament\Admin\Resources\CollectionResource\Pages\ListCollections;
use App\Filament\Admin\Resources\CollectionResource\Pages\ViewCollection;
use App\Filament\Admin\Resources\CollectionResource\RelationManagers\AllocationsRelationManager;
use App\Filament\Forms\ChileanNumberInput;
use App\Livewire\DocumentManager;
use App\Models\Collection;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Support\AdminTableColumns;
use App\Support\ChileanNumber;
use App\Support\FilterDate;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class CollectionResource extends Resource
{
    protected static ?string $model = Collection::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Recaudaciones';

    protected static ?string $modelLabel = 'Recaudacion';

    protected static ?string $pluralModelLabel = 'Recaudaciones';

    protected static string|UnitEnum|null $navigationGroup = 'Finanzas';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1])
            ->components([
                Group::make()
                    ->visibleOn('edit')
                    ->columnSpanFull()
                    ->schema([
                        static::metricsSection(),
                    ]),
                Grid::make(['default' => 1, 'xl' => 5])
                    ->columnSpanFull()
                    ->schema([
                        Group::make()
                            ->columnSpan(['default' => 1, 'xl' => 3])
                            ->schema([
                                Section::make('Información de la recaudación')
                                    ->description('Identifica el pago recibido y su propietario.')
                                    ->columns(['default' => 1, 'md' => 2])
                                    ->schema([
                                        Select::make('propietario_id')
                                            ->label('Propietario')
                                            ->relationship('propietario', 'nombre')
                                            ->getOptionLabelFromRecordUsing(fn ($record): string => $record->nombre_completo)
                                            ->searchable(['nombre', 'apellido'])
                                            ->preload()
                                            ->required()
                                            ->live()
                                            ->columnSpanFull()
                                            ->validationMessages([
                                                'required' => 'Debe seleccionar un propietario.',
                                            ]),
                                        ChileanNumberInput::make('amount')
                                            ->label('Monto recibido')
                                            ->required()
                                            ->minValue(0.01)
                                            ->prefix('$')
                                            ->rule('gt:0')
                                            ->live(onBlur: true)
                                            ->helperText('Ingrese el monto total recibido para este pago.')
                                            ->validationMessages([
                                                'required' => 'El monto es obligatorio.',
                                                'numeric' => 'El monto debe ser numérico.',
                                                'gt' => 'El monto debe ser mayor a 0.',
                                            ]),
                                        DatePicker::make('collection_date')
                                            ->label('Fecha de pago')
                                            ->native(false)
                                            ->displayFormat('d/m/Y')
                                            ->maxDate(now())
                                            ->required()
                                            ->validationMessages([
                                                'required' => 'La fecha de pago es obligatoria.',
                                                'max' => 'La fecha de pago no puede ser futura.',
                                            ]),
                                        Select::make('collection_method')
                                            ->label('Método de pago')
                                            ->native(false)
                                            ->required()
                                            ->options([
                                                CollectionMethod::Efectivo->value => CollectionMethod::Efectivo->getLabel(),
                                                CollectionMethod::Transferencia->value => CollectionMethod::Transferencia->getLabel(),
                                                CollectionMethod::Cheque->value => CollectionMethod::Cheque->getLabel(),
                                                CollectionMethod::Otro->value => CollectionMethod::Otro->getLabel(),
                                            ])
                                            ->validationMessages([
                                                'required' => 'Debe seleccionar el método de pago.',
                                            ]),
                                        TextInput::make('reference')
                                            ->label('Referencia')
                                            ->maxLength(255)
                                            ->helperText('Opcional: número de transferencia, cheque u otra referencia.'),
                                        Textarea::make('notes')
                                            ->label('Notas')
                                            ->rows(3)
                                            ->columnSpanFull()
                                            ->placeholder('Información adicional (opcional)'),
                                    ]),
                                Section::make('Documentos y comprobantes')
                                    ->description('PDF, JPG, PNG o WEBP — Máximo 10 MB por archivo.')
                                    ->visibleOn('create')
                                    ->schema([
                                        View::make('filament.admin.collections.create-documents-manager')
                                            ->columnSpanFull(),
                                    ]),
                                Section::make('Documentos y comprobantes')
                                    ->description('PDF, JPG, PNG o WEBP — Máximo 10 MB por archivo.')
                                    ->visibleOn('edit')
                                    ->schema([
                                        Livewire::make(DocumentManager::class, fn (?Collection $record): array => [
                                            'entity' => $record,
                                            'moduleKey' => $record ? DocumentService::moduleFor($record::class) : 'finanzas',
                                            'required' => false,
                                            'readOnly' => false,
                                            'embedded' => true,
                                            'heading' => 'Documentos y comprobantes',
                                            'description' => 'PDF, JPG, PNG o WEBP — Máximo 10 MB por archivo.',
                                            'variant' => 'collection',
                                        ])->key('collection-documents-edit')->columnSpanFull(),
                                    ]),
                            ]),
                        Group::make()
                            ->columnSpan(['default' => 1, 'xl' => 2])
                            ->schema(static::ownerContextSchema()),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1])
            ->components([
                TextEntry::make('collection_context')
                    ->hiddenLabel()
                    ->state(fn (Collection $record): string => 'Pago de gastos comunes · '.($record->propietario?->nombre_completo ?? '-'))
                    ->color('gray')
                    ->columnSpanFull(),
                static::metricsSection(),
                Grid::make(['default' => 1, 'xl' => 5])
                    ->columnSpanFull()
                    ->schema([
                        Group::make()
                            ->columnSpan(['default' => 1, 'xl' => 3])
                            ->schema([
                                Section::make('Información de la recaudación')
                                    ->description('Datos registrados de la recaudación.')
                                    ->columns(['default' => 1, 'md' => 2])
                                    ->schema([
                                        TextEntry::make('propietario.nombre_completo')
                                            ->label('Propietario')
                                            ->placeholder('-'),
                                        TextEntry::make('collection_date')
                                            ->label('Fecha de pago')
                                            ->date('d/m/Y')
                                            ->placeholder('-'),
                                        TextEntry::make('collection_method')
                                            ->label('Método de pago')
                                            ->formatStateUsing(fn (CollectionMethod|string $state): string => $state instanceof CollectionMethod ? $state->getLabel() : CollectionMethod::from($state)->getLabel())
                                            ->placeholder('-'),
                                        TextEntry::make('reference')
                                            ->label('Referencia')
                                            ->placeholder('Sin referencia'),
                                        TextEntry::make('confirmation_status')
                                            ->label('Confirmación')
                                            ->badge()
                                            ->formatStateUsing(fn (CollectionConfirmationStatus|string $state): string => static::getConfirmationLabel($state))
                                            ->color(fn (CollectionConfirmationStatus|string $state): string => static::getConfirmationColor($state)),
                                        TextEntry::make('submitted_by_owner')
                                            ->label('Enviado por socio')
                                            ->formatStateUsing(fn (bool|int|string $state): string => (bool) $state ? 'Sí' : 'No'),
                                        TextEntry::make('rejection_reason')
                                            ->label('Motivo de rechazo')
                                            ->placeholder('-')
                                            ->visible(fn (Collection $record): bool => filled($record->rejection_reason))
                                            ->columnSpanFull(),
                                        TextEntry::make('notes')
                                            ->label('Notas')
                                            ->placeholder('Sin notas registradas')
                                            ->columnSpanFull(),
                                    ]),
                                Livewire::make(DocumentManager::class, fn (Collection $record): array => [
                                    'entity' => $record,
                                    'moduleKey' => DocumentService::moduleFor($record::class),
                                    'required' => false,
                                    'readOnly' => false,
                                    'embedded' => true,
                                    'heading' => 'Documentos y comprobantes',
                                    'description' => 'PDF, JPG, PNG o WEBP · Máximo 10 MB por archivo.',
                                    'variant' => 'collection',
                                ])->key('collection-documents')->columnSpanFull(),
                            ]),
                        Group::make()
                            ->columnSpan(['default' => 1, 'xl' => 2])
                            ->schema(static::ownerContextSchema()),
                    ]),
            ]);
    }

    /** @return array<int, Section> */
    protected static function ownerContextSchema(): array
    {
        return [
            Section::make('Estado de cuenta del propietario')
                ->description(fn (Get $get, ?Collection $record): string => static::ownerLabel($get('propietario_id'), $record))
                ->columns(1)
                ->schema([
                    TextEntry::make('owner_pending')
                        ->label('Saldo pendiente actual')
                        ->state(fn (Get $get, ?Collection $record): string => static::ownerMoney($get('propietario_id'), $record, 'pending_balance'))
                        ->weight('bold')
                        ->size('lg')
                        ->extraAttributes(['class' => 'lf-amount-display'])
                        ->color(fn (Get $get, ?Collection $record): string => static::ownerAmount($get('propietario_id'), $record, 'pending_balance') > 0 ? 'warning' : 'success')
                        ->placeholder('-'),
                    TextEntry::make('owner_overdue')
                        ->label('Cobros vencidos')
                        ->state(fn (Get $get, ?Collection $record): string => static::ownerMoney($get('propietario_id'), $record, 'overdue'))
                        ->inlineLabel()
                        ->placeholder('-'),
                    TextEntry::make('owner_upcoming')
                        ->label('Por vencer')
                        ->state(fn (Get $get, ?Collection $record): string => static::ownerMoney($get('propietario_id'), $record, 'upcoming'))
                        ->inlineLabel()
                        ->placeholder('-'),
                    TextEntry::make('owner_credit')
                        ->label('Crédito disponible')
                        ->state(fn (Get $get, ?Collection $record): string => static::ownerMoney($get('propietario_id'), $record, 'credit_balance'))
                        ->inlineLabel()
                        ->placeholder('-'),
                    TextEntry::make('owner_account_hint')
                        ->hiddenLabel()
                        ->state('Gastos comunes, sin aportes por acciones.')
                        ->color('gray'),
                ]),
            Section::make('Aplicación del pago')
                ->columns(1)
                ->schema([
                    TextEntry::make('application_received')
                        ->label('Recibido')
                        ->state(fn (Get $get, ?Collection $record): string => static::money(static::resolveAmount($get('amount'), $record)))
                        ->inlineLabel()
                        ->weight('bold'),
                    TextEntry::make('application_applied')
                        ->label('Aplicado a cobros')
                        ->state(fn (?Collection $record): string => static::money((float) ($record?->applied_amount ?? 0)))
                        ->inlineLabel()
                        ->color('success'),
                    TextEntry::make('application_unapplied')
                        ->label('Sin aplicar')
                        ->state(fn (Get $get, ?Collection $record): string => static::money(static::resolveUnapplied($get('amount'), $record)))
                        ->inlineLabel()
                        ->color(fn (Get $get, ?Collection $record): string => static::resolveUnapplied($get('amount'), $record) > 0 ? 'warning' : 'success'),
                    View::make('filament.admin.collections.application-progress')
                        ->viewData(fn (Get $get, ?Collection $record): array => static::applicationProgressData($get, $record)),
                    TextEntry::make('status')
                        ->label('Estado')
                        ->badge()
                        ->formatStateUsing(fn (CollectionStatus|string|null $state): string => $state ? static::getStatusLabel($state) : 'Sin registrar')
                        ->color(fn (CollectionStatus|string|null $state): string => $state ? static::getStatusColor($state) : 'gray')
                        ->default(null),
                    TextEntry::make('application_hint')
                        ->hiddenLabel()
                        ->state('Registrar un pago no implica asignarlo automáticamente a cobros. El saldo pendiente solo cambia según las aplicaciones realizadas y las reglas del sistema.')
                        ->color('gray'),
                ]),
            Section::make('Confirmación y respaldo')
                ->schema([
                    TextEntry::make('confirmation_hint')
                        ->hiddenLabel()
                        ->state('Adjunta los comprobantes correspondientes. La confirmación del pago y su aplicación son estados independientes.')
                        ->color('gray'),
                ])
                ->compact(),
        ];
    }

    protected static function metricsSection(): Grid
    {
        return Grid::make(['default' => 1, 'md' => 3])
            ->columnSpanFull()
            ->schema([
                Section::make()
                    ->compact()
                    ->schema([
                        TextEntry::make('metric_amount')
                            ->label('Monto recibido')
                            ->state(fn (Collection $record): string => static::money((float) $record->amount))
                            ->weight('bold')
                            ->size('lg')
                            ->extraAttributes(['class' => 'lf-amount-display']),
                    ]),
                Section::make()
                    ->compact()
                    ->schema([
                        TextEntry::make('metric_applied')
                            ->label('Monto aplicado')
                            ->state(fn (Collection $record): string => static::money((float) $record->applied_amount))
                            ->weight('bold')
                            ->size('lg')
                            ->extraAttributes(['class' => 'lf-amount-display'])
                            ->color('success'),
                    ]),
                Section::make()
                    ->compact()
                    ->schema([
                        TextEntry::make('metric_unapplied')
                            ->label('Disponible sin aplicar')
                            ->state(fn (Collection $record): string => static::money((float) $record->unapplied_amount))
                            ->weight('bold')
                            ->size('lg')
                            ->extraAttributes(['class' => 'lf-amount-display'])
                            ->color(fn (Collection $record): string => (float) $record->unapplied_amount > 0 ? 'warning' : 'success'),
                    ]),
            ]);
    }

    protected static function resolveAmount(mixed $amount, ?Collection $record): float
    {
        $normalized = ChileanNumber::normalize($amount);
        if (is_numeric($normalized)) {
            return round((float) $normalized, 2);
        }

        return round((float) ($record?->amount ?? 0), 2);
    }

    protected static function resolveUnapplied(mixed $amount, ?Collection $record): float
    {
        if ($record) {
            return round((float) $record->unapplied_amount, 2);
        }

        return static::resolveAmount($amount, null);
    }

    /**
     * @return array{percent: int, label: string}
     */
    protected static function applicationProgressData(mixed $get, ?Collection $record): array
    {
        $amount = static::resolveAmount($get('amount'), $record);
        $applied = $record ? round((float) $record->applied_amount, 2) : 0.0;
        $percent = $amount > 0 ? (int) min(100, round(($applied / $amount) * 100)) : 0;

        return [
            'percent' => $percent,
            'label' => $percent.'% aplicado',
        ];
    }

    protected static function money(float $amount): string
    {
        return '$'.number_format($amount, 0, ',', '.');
    }

    protected static function ownerLabel(mixed $ownerId, ?Collection $record): string
    {
        $owner = static::resolveOwner($ownerId, $record);

        return $owner
            ? $owner->nombre_completo.' · Resumen actual'
            : 'Selecciona un propietario para consultar su saldo.';
    }

    protected static function ownerMoney(mixed $ownerId, ?Collection $record, string $key): string
    {
        $owner = static::resolveOwner($ownerId, $record);
        if (! $owner) {
            return '-';
        }

        return static::money(static::ownerAmount($ownerId, $record, $key));
    }

    protected static function ownerAmount(mixed $ownerId, ?Collection $record, string $key): float
    {
        $owner = static::resolveOwner($ownerId, $record);
        if (! $owner) {
            return 0.0;
        }

        $summary = static::ownerSummary($owner);

        return round((float) ($summary[$key] ?? 0), 2);
    }

    /** @return array<string, float> */
    protected static function ownerSummary(Propietario $owner): array
    {
        static $cache = [];
        $id = $owner->getKey();
        if (! isset($cache[$id])) {
            $account = app(AdminOwnerStatementService::class)->generate($owner);
            $balance = $account['summary'] ?? [];
            $cache[$id] = [
                'pending_balance' => round((float) ($balance['pending_balance'] ?? 0), 2),
                'credit_balance' => round((float) ($balance['credit_balance'] ?? 0), 2),
                'overdue' => round((float) ($account['overdue'] ?? 0), 2),
                'upcoming' => round((float) ($account['upcoming'] ?? 0), 2),
            ];
        }

        return $cache[$id];
    }

    protected static function resolveOwner(mixed $ownerId, ?Collection $record): ?Propietario
    {
        $id = is_numeric($ownerId) ? (int) $ownerId : null;
        $id ??= $record?->propietario_id ? (int) $record->propietario_id : null;

        if (! $id) {
            return null;
        }

        static $owners = [];
        if (! array_key_exists($id, $owners)) {
            $owners[$id] = Propietario::query()->find($id);
        }

        return $owners[$id];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('propietario')->withCount('allocations'))
            ->defaultSort('collection_date', 'desc')
            ->columns(AdminTableColumns::contentSized([
                TextColumn::make('propietario.nombre')
                    ->label('Propietario')
                    ->state(fn (Collection $record): string => $record->propietario?->nombre_completo ?? '-')
                    ->searchable(['nombre', 'apellido'])
                    ->sortable(['propietario.nombre', 'propietario.apellido'])
                    ->toggleable(),
                TextColumn::make('amount')
                    ->label('Monto')
                    ->money('CLP', locale: 'es_CL')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('collection_date')
                    ->label('Fecha de pago')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('collection_method')
                    ->label('Método')
                    ->badge()
                    ->formatStateUsing(fn (CollectionMethod|string $state): string => $state instanceof CollectionMethod ? $state->getLabel() : CollectionMethod::from($state)->getLabel())
                    ->color(fn (CollectionMethod|string $state): string => match ($state instanceof CollectionMethod ? $state : CollectionMethod::from($state)) {
                        CollectionMethod::Efectivo => 'success',
                        CollectionMethod::Transferencia => 'info',
                        CollectionMethod::Cheque => 'warning',
                        CollectionMethod::Otro => 'gray',
                    })
                    ->toggleable(),
                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (CollectionStatus|string $state): string => static::getStatusLabel($state))
                    ->color(fn (CollectionStatus|string $state): string => static::getStatusColor($state))
                    ->toggleable(),
                TextColumn::make('confirmation_status')
                    ->label('Confirmación')
                    ->badge()
                    ->formatStateUsing(fn (CollectionConfirmationStatus|string $state): string => static::getConfirmationLabel($state))
                    ->color(fn (CollectionConfirmationStatus|string $state): string => static::getConfirmationColor($state))
                    ->toggleable(),
                TextColumn::make('applied_amount')
                    ->label('Monto aplicado')
                    ->money('CLP', locale: 'es_CL')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('unapplied_amount')
                    ->label('Monto no aplicado')
                    ->money('CLP', locale: 'es_CL')
                    ->badge()
                    ->color(fn ($state): string => (float) $state > 0 ? 'warning' : 'success')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Creado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ]))
            ->filters([
                SelectFilter::make('propietario_id')
                    ->label('Propietario')
                    ->relationship('propietario', 'nombre')
                    ->getOptionLabelFromRecordUsing(fn ($record): string => $record->nombre_completo)
                    ->searchable(['nombre', 'apellido'])
                    ->preload(),
                SelectFilter::make('status')
                    ->label('Estado')
                    ->multiple()
                    ->options([
                        CollectionStatus::PendingApplication->value => 'Pendiente de aplicación',
                        CollectionStatus::PartiallyApplied->value => 'Parcialmente aplicado',
                        CollectionStatus::FullyApplied->value => 'Totalmente aplicado',
                        CollectionStatus::Cancelled->value => 'Cancelado',
                    ]),
                SelectFilter::make('confirmation_status')
                    ->label('Confirmación')
                    ->multiple()
                    ->options([
                        CollectionConfirmationStatus::Pending->value => 'Pendiente de confirmación',
                        CollectionConfirmationStatus::Confirmed->value => 'Confirmado',
                        CollectionConfirmationStatus::Rejected->value => 'Rechazado',
                    ]),
                SelectFilter::make('collection_method')
                    ->label('Método de pago')
                    ->multiple()
                    ->options([
                        CollectionMethod::Efectivo->value => CollectionMethod::Efectivo->getLabel(),
                        CollectionMethod::Transferencia->value => CollectionMethod::Transferencia->getLabel(),
                        CollectionMethod::Cheque->value => CollectionMethod::Cheque->getLabel(),
                        CollectionMethod::Otro->value => CollectionMethod::Otro->getLabel(),
                    ]),
                Filter::make('collection_date_range')
                    ->label('Rango fecha pago')
                    ->schema([
                        DatePicker::make('from')
                            ->label('Desde')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('until')
                            ->label('Hasta')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $from = FilterDate::normalise($data['from'] ?? null);
                        $until = FilterDate::normalise($data['until'] ?? null);

                        return $query
                            ->when(
                                $from,
                                fn (Builder $query): Builder => $query->whereDate('collection_date', '>=', $from),
                            )
                            ->when(
                                $until,
                                fn (Builder $query): Builder => $query->whereDate('collection_date', '<=', $until),
                            );
                    }),
                Filter::make('last_month_collections')
                    ->label('Recaudaciones del mes pasado')
                    ->query(function (Builder $query): Builder {
                        $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth();
                        $lastMonthEnd = now()->subMonthNoOverflow()->endOfMonth();

                        return $query->whereBetween('collection_date', [$lastMonthStart, $lastMonthEnd]);
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    Action::make('confirm_payment')
                        ->label('Confirmar pago')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->visible(fn (Collection $record): bool => $record->confirmation_status === CollectionConfirmationStatus::Pending)
                        ->requiresConfirmation()
                        ->modalHeading('Confirmar pago del socio')
                        ->modalDescription('El pago pasará a formar parte de los saldos y recaudaciones reconocidas.')
                        ->action(function (Collection $record): void {
                            $record->update([
                                'confirmation_status' => CollectionConfirmationStatus::Confirmed,
                                'rejection_reason' => null,
                                'reviewed_by' => auth()->id(),
                                'reviewed_at' => now(),
                            ]);

                            Notification::make()
                                ->title('Pago confirmado')
                                ->success()
                                ->send();
                        }),
                    Action::make('reject_payment')
                        ->label('Rechazar pago')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn (Collection $record): bool => $record->confirmation_status === CollectionConfirmationStatus::Pending)
                        ->form([
                            Textarea::make('rejection_reason')
                                ->label('Motivo de rechazo')
                                ->required()
                                ->maxLength(1000)
                                ->validationMessages([
                                    'required' => 'Debe indicar el motivo del rechazo.',
                                ]),
                        ])
                        ->modalHeading('Rechazar pago del socio')
                        ->modalDescription('El rechazo es definitivo. El socio podrá eliminar el pago y enviar uno nuevo.')
                        ->modalSubmitActionLabel('Rechazar pago')
                        ->action(function (Collection $record, array $data): void {
                            $record->update([
                                'confirmation_status' => CollectionConfirmationStatus::Rejected,
                                'rejection_reason' => $data['rejection_reason'],
                                'reviewed_by' => auth()->id(),
                                'reviewed_at' => now(),
                            ]);

                            Notification::make()
                                ->title('Pago rechazado')
                                ->body('El socio podrá ver el motivo en Mis pagos.')
                                ->success()
                                ->send();
                        }),
                    Action::make('apply_automatically')
                        ->label('Aplicar automáticamente')
                        ->icon('heroicon-o-calculator')
                        ->color('success')
                        ->visible(fn (Collection $record): bool => static::canApplyCollection($record))
                        ->requiresConfirmation()
                        ->modalHeading('Aplicar pago automáticamente')
                        ->modalDescription(fn (Collection $record): string => static::buildAutomaticPreviewDescription($record))
                        ->modalSubmitActionLabel('Aplicar pago')
                        ->action(function (Collection $record): void {
                            try {
                                $allocationCount = static::applyAutomatically($record);

                                Notification::make()
                                    ->title('Recaudacion aplicado correctamente')
                                    ->body("Se generaron {$allocationCount} asignaciones.")
                                    ->success()
                                    ->send();
                            } catch (DomainException $exception) {
                                Notification::make()
                                    ->title('No se pudo aplicar el pago')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            } catch (\Throwable $exception) {
                                Notification::make()
                                    ->title('Error inesperado al aplicar el pago')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('apply_manually')
                        ->label('Aplicar manualmente')
                        ->icon('heroicon-o-pencil-square')
                        ->color('primary')
                        ->visible(fn (Collection $record): bool => static::canApplyCollection($record))
                        ->modalHeading('Aplicar pago manualmente')
                        ->modalDescription(fn (Collection $record): string => 'Saldo disponible para aplicar: $'.number_format((float) $record->unapplied_amount, 0, ',', '.'))
                        ->modalSubmitActionLabel('Aplicar manualmente')
                        ->form([
                            Repeater::make('allocations')
                                ->label('Asignaciones')
                                ->defaultItems(1)
                                ->minItems(1)
                                ->schema([
                                    Select::make('charge_id')
                                        ->label('Cobro')
                                        ->required()
                                        ->searchable()
                                        ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                        ->options(fn (Collection $record): array => static::getAvailableChargeOptions($record))
                                        ->helperText('Solo se muestran cobros impagos del mismo propietario.'),
                                    ChileanNumberInput::make('amount')
                                        ->label('Monto a aplicar')
                                        ->required()
                                        ->minValue(0.01)
                                        ->prefix('$')
                                        ->validationMessages([
                                            'required' => 'Debe ingresar el monto a aplicar.',
                                            'min' => 'El monto debe ser mayor a 0.',
                                        ]),
                                ])
                                ->validationMessages([
                                    'min' => 'Debe ingresar al menos una asignación.',
                                ]),
                        ])
                        ->action(function (Collection $record, array $data): void {
                            try {
                                $allocationCount = static::applyManually($record, $data['allocations'] ?? []);

                                Notification::make()
                                    ->title('Recaudacion aplicado manualmente')
                                    ->body("Se generaron {$allocationCount} asignaciones.")
                                    ->success()
                                    ->send();
                            } catch (ValidationException $exception) {
                                throw $exception;
                            } catch (DomainException $exception) {
                                Notification::make()
                                    ->title('No se pudo aplicar manualmente')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            } catch (\Throwable $exception) {
                                Notification::make()
                                    ->title('Error inesperado al aplicar manualmente')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    EditAction::make()
                        ->visible(fn (Collection $record): bool => static::canEdit($record)),
                    Action::make('cancel_payment')
                        ->label('Cancelar pago')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->visible(fn (Collection $record): bool => $record->status !== CollectionStatus::Cancelled)
                        ->requiresConfirmation()
                        ->modalHeading('Cancelar pago')
                        ->modalDescription('Esta acción marcará el pago como cancelado y bloqueará su edición.')
                        ->action(function (Collection $record): void {
                            static::cancelCollection($record);

                            Notification::make()
                                ->title('Recaudacion cancelado')
                                ->success()
                                ->send();
                        }),
                    DeleteAction::make()
                        ->requiresConfirmation()
                        ->visible(fn (Collection $record): bool => static::canDelete($record)),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('apply_automatically')
                        ->label('Aplicar automáticamente')
                        ->icon('heroicon-o-calculator')
                        ->color('success')
                        ->authorize(fn (): bool => static::canAccess())
                        ->requiresConfirmation()
                        ->modalHeading('Aplicar recaudaciones seleccionadas')
                        ->modalDescription('Cada recaudación se aplicará a los cobros pendientes de su propietario, por antigüedad. Si una no puede aplicarse, se revertirá toda la selección.')
                        ->action(function (EloquentCollection $records): void {
                            try {
                                $result = app(BulkCollectionApplicationService::class)->applyAutomatically($records, auth()->user());
                                Notification::make()
                                    ->title('Recaudaciones aplicadas')
                                    ->body("{$result['payments']} recaudaciones · {$result['allocations']} aplicaciones generadas.")
                                    ->success()
                                    ->send();
                            } catch (DomainException $exception) {
                                Notification::make()
                                    ->title('No se aplicó ninguna recaudación')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make()
                        ->authorize(fn (): bool => static::canAccess())
                        ->requiresConfirmation()
                        ->authorizeIndividualRecords(fn (Collection $record): bool => static::canDelete($record)),
                ]),
            ]);
    }

    /**
     * @param  array<int, array{charge_id?: int|string|null, amount?: float|int|string|null}>  $allocations
     */
    public static function applyManually(Collection $payment, array $allocations): int
    {
        if ($allocations === []) {
            throw ValidationException::withMessages([
                'allocations' => 'Debe ingresar al menos una asignación manual.',
            ]);
        }

        $normalized = [];
        $usedCharges = [];
        $requestedTotal = 0.0;

        foreach ($allocations as $index => $allocation) {
            $chargeId = (int) ($allocation['charge_id'] ?? 0);
            $amount = round((float) ($allocation['amount'] ?? 0), 2);

            if ($chargeId <= 0) {
                throw ValidationException::withMessages([
                    "allocations.{$index}.charge_id" => 'Debe seleccionar un cobro válido.',
                ]);
            }

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    "allocations.{$index}.amount" => 'El monto a aplicar debe ser mayor a 0.',
                ]);
            }

            if (in_array($chargeId, $usedCharges, true)) {
                throw ValidationException::withMessages([
                    "allocations.{$index}.charge_id" => 'No puede repetir el mismo cobro en más de una línea.',
                ]);
            }

            $usedCharges[] = $chargeId;
            $requestedTotal = round($requestedTotal + $amount, 2);

            $normalized[] = [
                'charge_id' => $chargeId,
                'amount' => $amount,
            ];
        }

        if ($requestedTotal > (float) $payment->unapplied_amount) {
            throw ValidationException::withMessages([
                'allocations' => 'La suma de asignaciones excede el saldo no aplicado del pago.',
            ]);
        }

        $service = app(CollectionApplicationService::class);
        $createdAllocations = $service->applyCollectionManually($payment, $normalized);

        return $createdAllocations->count();
    }

    public static function applyAutomatically(Collection $payment): int
    {
        $service = app(CollectionApplicationService::class);
        $createdAllocations = $service->applyCollectionAutomatically($payment);

        return $createdAllocations->count();
    }

    public static function cancelCollection(Collection $payment): void
    {
        $payment->update([
            'status' => CollectionStatus::Cancelled,
        ]);
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess()
            && $record instanceof Collection
            && $record->confirmation_status !== CollectionConfirmationStatus::Rejected
            && in_array($record->status, [CollectionStatus::PendingApplication, CollectionStatus::PartiallyApplied], true);
    }

    public static function canDelete(Model $record): bool
    {
        return static::canAccess()
            && $record instanceof Collection
            && ! $record->allocations()->exists();
    }

    public static function getRelations(): array
    {
        return [
            AllocationsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCollections::route('/'),
            'create' => CreateCollection::route('/create'),
            'view' => ViewCollection::route('/{record}'),
            'edit' => EditCollection::route('/{record}/edit'),
        ];
    }

    public static function canApplyCollection(Collection $payment): bool
    {
        return $payment->confirmation_status === CollectionConfirmationStatus::Confirmed
            && in_array($payment->status, [CollectionStatus::PendingApplication, CollectionStatus::PartiallyApplied], true);
    }

    public static function manualApplyAction(string $name = 'apply_manually'): Action
    {
        return Action::make($name)
            ->label('Aplicar manualmente')
            ->icon('heroicon-o-pencil-square')
            ->color('primary')
            ->visible(fn (Collection $record): bool => static::canApplyCollection($record))
            ->modalHeading('Aplicar pago manualmente')
            ->modalDescription(fn (Collection $record): string => 'Saldo disponible para aplicar: $'.number_format((float) $record->unapplied_amount, 0, ',', '.'))
            ->modalSubmitActionLabel('Aplicar manualmente')
            ->form([
                Repeater::make('allocations')
                    ->label('Asignaciones')
                    ->defaultItems(1)
                    ->minItems(1)
                    ->schema([
                        Select::make('charge_id')
                            ->label('Cobro')
                            ->required()
                            ->searchable()
                            ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                            ->options(fn (Collection $record): array => static::getAvailableChargeOptions($record))
                            ->helperText('Solo se muestran cobros impagos del mismo propietario.'),
                        ChileanNumberInput::make('amount')
                            ->label('Monto a aplicar')
                            ->required()
                            ->minValue(0.01)
                            ->prefix('$')
                            ->validationMessages([
                                'required' => 'Debe ingresar el monto a aplicar.',
                                'min' => 'El monto debe ser mayor a 0.',
                            ]),
                    ])
                    ->validationMessages([
                        'min' => 'Debe ingresar al menos una asignación.',
                    ]),
            ])
            ->action(function (Collection $record, array $data): void {
                try {
                    $allocationCount = static::applyManually($record, $data['allocations'] ?? []);
                    Notification::make()->title('Recaudación aplicada manualmente')->body("Se generaron {$allocationCount} asignaciones.")->success()->send();
                } catch (ValidationException $exception) {
                    throw $exception;
                } catch (DomainException $exception) {
                    Notification::make()->title('No se pudo aplicar manualmente')->body($exception->getMessage())->danger()->send();
                } catch (\Throwable $exception) {
                    Notification::make()->title('Error inesperado al aplicar manualmente')->body($exception->getMessage())->danger()->send();
                }
            });
    }

    /**
     * @return array<int, string>
     */
    protected static function getAvailableChargeOptions(Collection $payment): array
    {
        return PartnerCharge::query()
            ->where('propietario_id', $payment->propietario_id)
            ->unpaid()
            ->orderByRaw('due_date IS NULL ASC, due_date ASC')
            ->orderBy('created_at', 'asc')
            ->get()
            ->mapWithKeys(function (PartnerCharge $charge): array {
                $description = $charge->description ?: "Cobro #{$charge->id}";
                $cleanDescription = Str::limit($description, 50);

                return [
                    $charge->id => sprintf(
                        '#%d · %s · Saldo %s',
                        $charge->id,
                        $cleanDescription,
                        '$'.number_format((float) $charge->remaining_amount, 0, ',', '.'),
                    ),
                ];
            })
            ->all();
    }

    public static function buildAutomaticPreviewDescription(Collection $payment): string
    {
        $preview = app(CollectionApplicationService::class)->previewAutomaticAllocation($payment);

        if (($preview['allocations'] ?? []) === []) {
            return 'No hay cobros pendientes para aplicar automáticamente este pago.';
        }

        $rows = collect($preview['allocations'])
            ->take(5)
            ->map(fn (array $allocation): string => sprintf(
                '• Cobro #%d: %s',
                (int) $allocation['charge_id'],
                '$'.number_format((float) $allocation['allocation_amount'], 0, ',', '.'),
            ))
            ->implode("\n");

        $extraCount = max(0, count($preview['allocations']) - 5);

        $summary = sprintf(
            "Se aplicarán %d asignaciones por un total de %s.\nSaldo remanente del pago: %s.",
            count($preview['allocations']),
            '$'.number_format((float) $preview['total_allocated'], 0, ',', '.'),
            '$'.number_format((float) $preview['remaining_credit'], 0, ',', '.'),
        );

        if ($extraCount > 0) {
            return $summary."\n\n".$rows."\n… y {$extraCount} asignaciones más.";
        }

        return $summary."\n\n".$rows;
    }

    protected static function getStatusLabel(CollectionStatus|string $state): string
    {
        $status = $state instanceof CollectionStatus ? $state : CollectionStatus::from($state);

        return match ($status) {
            CollectionStatus::PendingApplication => 'Pendiente de aplicación',
            CollectionStatus::PartiallyApplied => 'Parcialmente aplicado',
            CollectionStatus::FullyApplied => 'Totalmente aplicado',
            CollectionStatus::Cancelled => 'Cancelado',
        };
    }

    protected static function getStatusColor(CollectionStatus|string $state): string
    {
        $status = $state instanceof CollectionStatus ? $state : CollectionStatus::from($state);

        return match ($status) {
            CollectionStatus::PendingApplication => 'gray',
            CollectionStatus::PartiallyApplied => 'warning',
            CollectionStatus::FullyApplied => 'success',
            CollectionStatus::Cancelled => 'danger',
        };
    }

    public static function getStatusBadgeColor(CollectionStatus|string $state): string
    {
        return static::getStatusColor($state);
    }

    public static function getStatusBadgeLabel(CollectionStatus|string $state): string
    {
        return static::getStatusLabel($state);
    }

    public static function getConfirmationLabel(CollectionConfirmationStatus|string $state): string
    {
        $status = $state instanceof CollectionConfirmationStatus ? $state : CollectionConfirmationStatus::from($state);

        return match ($status) {
            CollectionConfirmationStatus::Pending => 'Pendiente de confirmación',
            CollectionConfirmationStatus::Confirmed => 'Confirmado',
            CollectionConfirmationStatus::Rejected => 'Rechazado',
        };
    }

    public static function getConfirmationColor(CollectionConfirmationStatus|string $state): string
    {
        $status = $state instanceof CollectionConfirmationStatus ? $state : CollectionConfirmationStatus::from($state);

        return match ($status) {
            CollectionConfirmationStatus::Pending => 'warning',
            CollectionConfirmationStatus::Confirmed => 'success',
            CollectionConfirmationStatus::Rejected => 'danger',
        };
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = Collection::query()
            ->pendingConfirmation()
            ->where('status', '!=', CollectionStatus::Cancelled->value)
            ->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }
}
