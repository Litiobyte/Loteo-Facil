<?php

namespace App\Filament\Owner\Resources\Collections;

use App\Domain\Collections\Enums\CollectionConfirmationStatus;
use App\Domain\Collections\Enums\CollectionMethod;
use App\Domain\Collections\Enums\CollectionStatus;
use App\Filament\Forms\ChileanNumberInput;
use App\Filament\Forms\FinancialReceipt;
use App\Filament\Owner\Resources\Collections\Pages\CreateCollection;
use App\Filament\Owner\Resources\Collections\Pages\ListMyCollections;
use App\Filament\Owner\Resources\Collections\Pages\ViewCollection;
use App\Models\Collection;
use App\Support\FilterDate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class MyCollectionsResource extends Resource
{
    protected static ?string $model = Collection::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = 'Finanzas';

    protected static ?string $navigationLabel = 'Mis pagos';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'Pago';

    protected static ?string $pluralModelLabel = 'Mis pagos';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Enviar pago')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'lg' => 2])
                    ->schema([
                        Grid::make(['default' => 1, 'md' => 2])
                            ->columnSpan(1)
                            ->schema([
                                DatePicker::make('collection_date')
                                    ->label('Fecha de pago')
                                    ->native(false)
                                    ->displayFormat('d/m/Y')
                                    ->default(now())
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
                                        CollectionMethod::Transferencia->value => CollectionMethod::Transferencia->getLabel(),
                                        CollectionMethod::Cheque->value => CollectionMethod::Cheque->getLabel(),
                                        CollectionMethod::Efectivo->value => CollectionMethod::Efectivo->getLabel(),
                                        CollectionMethod::Otro->value => CollectionMethod::Otro->getLabel(),
                                    ]),
                                ChileanNumberInput::make('amount')
                                    ->label('Monto')
                                    ->required()
                                    ->minValue(0.01)
                                    ->prefix('$')
                                    ->rule('gt:0')
                                    ->validationMessages([
                                        'required' => 'El monto es obligatorio.',
                                        'gt' => 'El monto debe ser mayor a 0.',
                                    ]),
                                TextInput::make('reference')
                                    ->label('Referencia')
                                    ->maxLength(255)
                                    ->helperText('Número de transferencia, depósito, cheque u otra referencia.'),
                                Textarea::make('notes')
                                    ->label('Notas')
                                    ->rows(3)
                                    ->columnSpanFull(),
                            ]),
                        Section::make('Comprobante (opcional)')
                            ->columnSpan(1)
                            ->schema(FinancialReceipt::fields()),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ViewCollection::buildInfolist($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('collection_date', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->formatStateUsing(fn (mixed $state): string => '#'.str_pad((string) $state, 3, '0', STR_PAD_LEFT))
                    ->sortable(),
                TextColumn::make('collection_date')
                    ->label('Fecha')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('collection_method')
                    ->label('Método')
                    ->badge()
                    ->formatStateUsing(fn (CollectionMethod|string $state): string => static::paymentMethodLabel($state))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Monto')
                    ->money('CLP', locale: 'es_CL')
                    ->sortable()
                    ->summarize(Sum::make()->money('CLP', locale: 'es_CL')),
                TextColumn::make('confirmation_status')
                    ->label('Estado')
                    ->badge()
                    ->formatStateUsing(fn (CollectionConfirmationStatus|string $state): string => static::confirmationLabel($state))
                    ->color(fn (CollectionConfirmationStatus|string $state): string => static::confirmationColor($state)),
                TextColumn::make('reference')
                    ->label('Referencia')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('notes')
                    ->label('Notas')
                    ->limit(40),
            ])
            ->filters([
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
                    ->label('Rango de fechas')
                    ->schema([
                        DatePicker::make('from')->label('Desde')->native(false),
                        DatePicker::make('to')->label('Hasta')->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $from = FilterDate::normalise($data['from'] ?? null);
                        $to = FilterDate::normalise($data['to'] ?? null);

                        return $query
                            ->when($from, fn (Builder $query): Builder => $query->whereDate('collection_date', '>=', $from))
                            ->when($to, fn (Builder $query): Builder => $query->whereDate('collection_date', '<=', $to));
                    }),
                Filter::make('quick_last_month')
                    ->label('Último mes')
                    ->query(fn (Builder $query): Builder => $query->whereDate('collection_date', '>=', now()->subMonthNoOverflow()->startOfDay()->toDateString())),
                Filter::make('quick_last_three_months')
                    ->label('Últimos 3 meses')
                    ->query(fn (Builder $query): Builder => $query->whereDate('collection_date', '>=', now()->subMonthsNoOverflow(3)->startOfDay()->toDateString())),
                Filter::make('quick_this_year')
                    ->label('Este año')
                    ->query(fn (Builder $query): Builder => $query->whereYear('collection_date', now()->year)),
            ])
            ->recordActions([
                Action::make('detail')
                    ->label('Ver detalle')
                    ->authorize(fn (Collection $record): bool => static::canView($record))
                    ->modalHeading('Detalle del pago')
                    ->modalContent(fn (Collection $record) => view('filament.owner.pages.partials.mis-pagos-detail', [
                        'payment' => $record,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Cerrar'),
            ])
            ->emptyStateHeading('Sin pagos registrados')
            ->emptyStateDescription('Cuando registremos pagos asociados a tus cobros, aparecerán aquí.');
    }

    public static function getEloquentQuery(): Builder
    {
        $propietarioId = Auth::user()?->propietario?->id;

        if (! $propietarioId) {
            return parent::getEloquentQuery()->whereRaw('1 = 0');
        }

        return parent::getEloquentQuery()->where('propietario_id', $propietarioId);
    }

    public static function canCreate(): bool
    {
        return Auth::user()?->propietario !== null;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canView(Model $record): bool
    {
        return $record instanceof Collection
            && $record->propietario_id === Auth::user()?->propietario?->id;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMyCollections::route('/'),
            'create' => CreateCollection::route('/create'),
            'view' => ViewCollection::route('/{record}'),
        ];
    }

    public static function paymentMethodLabel(CollectionMethod|string $state): string
    {
        $method = $state instanceof CollectionMethod ? $state : CollectionMethod::from($state);

        return $method->getLabel();
    }

    public static function statusLabel(CollectionStatus|string $state): string
    {
        $status = $state instanceof CollectionStatus ? $state : CollectionStatus::from($state);

        return $status === CollectionStatus::Cancelled ? 'Cancelado' : 'Registrado';
    }

    public static function statusColor(CollectionStatus|string $state): string
    {
        $status = $state instanceof CollectionStatus ? $state : CollectionStatus::from($state);

        return $status === CollectionStatus::Cancelled ? 'danger' : 'success';
    }

    public static function confirmationLabel(CollectionConfirmationStatus|string $state): string
    {
        $status = $state instanceof CollectionConfirmationStatus ? $state : CollectionConfirmationStatus::from($state);

        return match ($status) {
            CollectionConfirmationStatus::Pending => 'Pendiente de confirmación',
            CollectionConfirmationStatus::Confirmed => 'Confirmado',
            CollectionConfirmationStatus::Rejected => 'Rechazado',
        };
    }

    public static function confirmationColor(CollectionConfirmationStatus|string $state): string
    {
        $status = $state instanceof CollectionConfirmationStatus ? $state : CollectionConfirmationStatus::from($state);

        return match ($status) {
            CollectionConfirmationStatus::Pending => 'warning',
            CollectionConfirmationStatus::Confirmed => 'success',
            CollectionConfirmationStatus::Rejected => 'danger',
        };
    }
}
