<?php

namespace App\Filament\Admin\Resources;

use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionMethod;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Domain\Collections\Services\BulkCollectionApplicationService;
use App\Domain\Collections\Services\CollectionApplicationService;
use App\Filament\Admin\Resources\CollectionResource\Pages\CreateCollection;
use App\Filament\Admin\Resources\CollectionResource\Pages\EditCollection;
use App\Filament\Admin\Resources\CollectionResource\Pages\ListCollections;
use App\Filament\Admin\Resources\CollectionResource\Pages\ViewCollection;
use App\Filament\Admin\Resources\CollectionResource\RelationManagers\AllocationsRelationManager;
use App\Filament\Forms\ChileanNumberInput;
use App\Filament\Forms\FinancialReceipt;
use App\Models\Collection;
use App\Models\PartnerCharge;
use App\Support\AdminTableColumns;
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
use Filament\Schemas\Components\Section;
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
            ->components([
                Section::make()
                    ->compact()
                    ->divided()
                    ->schema([
                        Section::make('Información del Recaudacion')
                            ->contained(false)
                            ->compact()
                            ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                            ->schema([
                                Select::make('propietario_id')
                                    ->label('Propietario')
                                    ->relationship('propietario', 'nombre')
                                    ->getOptionLabelFromRecordUsing(fn ($record): string => $record->nombre_completo)
                                    ->searchable(['nombre', 'apellido'])
                                    ->preload()
                                    ->required()
                                    ->validationMessages([
                                        'required' => 'Debe seleccionar un propietario.',
                                    ]),
                                ChileanNumberInput::make('amount')
                                    ->label('Monto')
                                    ->required()
                                    ->minValue(0.01)
                                    ->prefix('$')
                                    ->rule('gt:0')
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
                                    ->columnSpanFull(),
                            ]),
                        Section::make('Comprobante (opcional)')
                            ->visibleOn('create')
                            ->contained(false)
                            ->compact()
                            ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                            ->schema(FinancialReceipt::fields()),
                        Section::make('Aplicación del Recaudacion')
                            ->visibleOn('edit')
                            ->contained(false)
                            ->compact()
                            ->columns(3)
                            ->schema([
                                Select::make('status')
                                    ->label('Estado')
                                    ->native(false)
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->options([
                                        CollectionStatus::PendingApplication->value => 'Pendiente de aplicación',
                                        CollectionStatus::PartiallyApplied->value => 'Parcialmente aplicado',
                                        CollectionStatus::FullyApplied->value => 'Totalmente aplicado',
                                        CollectionStatus::Cancelled->value => 'Cancelado',
                                    ]),
                                ChileanNumberInput::make('applied_amount')
                                    ->label('Monto aplicado')
                                    ->prefix('$')
                                    ->disabled()
                                    ->dehydrated(false),
                                ChileanNumberInput::make('unapplied_amount')
                                    ->label('Monto no aplicado')
                                    ->prefix('$')
                                    ->disabled()
                                    ->dehydrated(false),
                            ]),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Resumen del Recaudacion')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('propietario.nombre_completo')
                            ->label('Propietario'),
                        TextEntry::make('collection_date')
                            ->label('Fecha de pago')
                            ->date('d/m/Y'),
                        TextEntry::make('collection_method')
                            ->label('Método')
                            ->formatStateUsing(fn (CollectionMethod|string $state): string => $state instanceof CollectionMethod ? $state->getLabel() : CollectionMethod::from($state)->getLabel()),
                        TextEntry::make('amount')
                            ->label('Monto total')
                            ->money('CLP', locale: 'es_CL'),
                        TextEntry::make('applied_amount')
                            ->label('Monto aplicado')
                            ->money('CLP', locale: 'es_CL'),
                        TextEntry::make('unapplied_amount')
                            ->label('Monto no aplicado')
                            ->money('CLP', locale: 'es_CL'),
                        TextEntry::make('status')
                            ->label('Estado')
                            ->badge()
                            ->formatStateUsing(fn (CollectionStatus|string $state): string => static::getStatusLabel($state))
                            ->color(fn (CollectionStatus|string $state): string => static::getStatusColor($state)),
                        TextEntry::make('confirmation_status')
                            ->label('Confirmación')
                            ->badge()
                            ->formatStateUsing(fn (CollectionConfirmationStatus|string $state): string => static::getConfirmationLabel($state))
                            ->color(fn (CollectionConfirmationStatus|string $state): string => static::getConfirmationColor($state)),
                        TextEntry::make('submitted_by_owner')
                            ->label('Enviado por socio')
                            ->formatStateUsing(fn (bool|int|string $state): string => (bool) $state ? 'Sí' : 'No'),
                        TextEntry::make('reference')
                            ->label('Referencia')
                            ->placeholder('-'),
                        TextEntry::make('rejection_reason')
                            ->label('Motivo de rechazo')
                            ->placeholder('-')
                            ->columnSpanFull(),
                        TextEntry::make('notes')
                            ->label('Notas')
                            ->placeholder('-')
                            ->columnSpanFull(),
                    ]),
            ]);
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
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, string $date): Builder => $query->whereDate('collection_date', '>=', $date),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, string $date): Builder => $query->whereDate('collection_date', '<=', $date),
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

    protected static function canApplyCollection(Collection $payment): bool
    {
        return $payment->confirmation_status === CollectionConfirmationStatus::Confirmed
            && in_array($payment->status, [CollectionStatus::PendingApplication, CollectionStatus::PartiallyApplied], true);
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

    protected static function buildAutomaticPreviewDescription(Collection $payment): string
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
