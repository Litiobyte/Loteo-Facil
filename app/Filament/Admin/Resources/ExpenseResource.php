<?php

namespace App\Filament\Admin\Resources;

use App\Domain\Balances\Services\CashBalanceService;
use App\Domain\Expenses\Enums\ExpenseDistributionType;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Services\ChargeGenerationService;
use App\Domain\Expenses\Services\ExpenseDistributionReversalService;
use App\Domain\Expenses\Services\ExpenseDistributionService;
use App\Domain\Expenses\Services\ExpenseFundingPaymentService;
use App\Domain\Expenses\Services\RecurringExpenseService;
use App\Domain\Imports\Services\FinancialExpenseImportService;
use App\Domain\Owners\Enums\PropietarioStatus;
use App\Filament\Admin\Resources\ExpenseResource\Pages\CreateExpense;
use App\Filament\Admin\Resources\ExpenseResource\Pages\EditExpense;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ListExpenses;
use App\Filament\Admin\Resources\ExpenseResource\Pages\ViewExpense;
use App\Filament\Forms\ChileanNumberInput;
use App\Filament\Forms\ExpenseAttachments;
use App\Filament\Forms\FinancialReceipt;
use App\Models\CommunitySetting;
use App\Models\Expense;
use App\Models\Propietario;
use App\Support\AdminTableColumns;
use App\Support\ChileanNumber;
use App\Support\FilterDate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-currency-dollar';

    protected static ?string $navigationLabel = 'Gastos';

    protected static ?string $modelLabel = 'Gasto';

    protected static ?string $pluralModelLabel = 'Gastos';

    protected static string|UnitEnum|null $navigationGroup = 'Finanzas';

    protected static ?int $navigationSort = 10;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(1)
                    ->columnSpanFull()
                    ->disabled(fn (string $operation, ?Expense $record): bool => $operation === 'edit' && $record && ! static::canEdit($record))
                    ->extraAttributes(['class' => 'expense-workspace'])
                    ->schema([
                        Section::make()
                            ->compact()
                            ->divided()
                            ->extraAttributes(['class' => 'expense-sheet'])
                            ->schema([
                                Section::make('Información general')
                                    ->description('Identifica el gasto y su proveedor.')
                                    ->contained(false)
                                    ->compact()
                                    ->columns(['default' => 1, 'md' => 2])
                                    ->schema([
                                        TextInput::make('title')
                                            ->label('Título')
                                            ->required()
                                            ->maxLength(200)
                                            ->columnSpanFull()
                                            ->placeholder('Ej. Mantención de caminos'),
                                        Select::make('expense_category_id')
                                            ->disabled(fn (?Expense $record): bool => $record?->status === ExpenseStatus::Distributed)
                                            ->label('Categoría')
                                            ->relationship('category', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->createOptionForm([
                                                TextInput::make('name')
                                                    ->label('Nombre')
                                                    ->required()
                                                    ->maxLength(100)
                                                    ->unique(table: 'expense_categories', column: 'name'),
                                                Textarea::make('description')
                                                    ->label('Descripción')
                                                    ->rows(3)
                                                    ->maxLength(500),
                                                Toggle::make('is_active')
                                                    ->label('Activa')
                                                    ->default(true)
                                                    ->required(),
                                            ]),
                                        Select::make('supplier_id')
                                            ->disabled(fn (?Expense $record): bool => $record?->status === ExpenseStatus::Distributed)
                                            ->label('Proveedor')
                                            ->relationship('supplier', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->nullable()
                                            ->createOptionForm(SupplierResource::fields(ignoreRecord: false)),
                                    ]),
                                Section::make('Configuración del gasto')
                                    ->disabled(fn (?Expense $record): bool => $record?->status === ExpenseStatus::Distributed)
                                    ->description('Importe, fechas y criterio de distribución.')
                                    ->contained(false)
                                    ->compact()
                                    ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                                    ->schema([
                                        ChileanNumberInput::make('amount')
                                            ->validatedWhenNotDehydrated(false)
                                            ->label('Monto')
                                            ->required()
                                            ->prefix('$')
                                            ->minValue(1)
                                            ->rule('gt:0'),
                                        DatePicker::make('expense_date')
                                            ->validatedWhenNotDehydrated(false)
                                            ->label('Fecha de gasto')
                                            ->required()
                                            ->native(false)
                                            ->displayFormat('d/m/Y')
                                            ->maxDate(fn (): Carbon => now()->addMonthsNoOverflow(6))
                                            ->validationMessages(['maxDate' => 'La fecha de gasto no puede ser mayor a 6 meses en el futuro.'])
                                            ->helperText('Permite fechas futuras hasta 6 meses.')
                                            ->live(),
                                        DatePicker::make('due_date')
                                            ->validatedWhenNotDehydrated(false)
                                            ->label('Fecha de vencimiento')
                                            ->native(false)
                                            ->displayFormat('d/m/Y')
                                            ->afterOrEqual('expense_date')
                                            ->validationMessages(['afterOrEqual' => 'La fecha de vencimiento debe ser igual o posterior a la fecha de gasto.'])
                                            ->helperText('Vacío: vence en la fecha del gasto.'),
                                        Select::make('distribution_type')
                                            ->validatedWhenNotDehydrated(false)
                                            ->label('Tipo de distribución')
                                            ->required()
                                            ->native(false)
                                            ->options(fn (): array => ExpenseDistributionType::availableOptions())
                                            ->live()
                                            ->columnSpan(['default' => 1, 'xl' => 2]),
                                        Toggle::make('is_recurring')
                                            ->label('Gasto mensual (fijo)')
                                            ->default(false)
                                            ->live()
                                            ->disabledOn('edit'),
                                        DatePicker::make('recurrence_end_date')
                                            ->validatedWhenNotDehydrated(false)
                                            ->label('Fin de recurrencia')
                                            ->visible(fn (callable $get): bool => (bool) $get('is_recurring'))
                                            ->disabled(fn (string $operation, callable $get): bool => $operation === 'edit' || ! $get('is_recurring'))
                                            ->required(fn (callable $get): bool => (bool) $get('is_recurring'))
                                            ->after('expense_date')
                                            ->maxDate(fn (callable $get): ?Carbon => $get('expense_date') ? Carbon::parse($get('expense_date'))->addMonthsNoOverflow(12)->subDay() : null)
                                            ->helperText('Hasta 12 instancias, incluida la primera.'),
                                    ]),
                                Section::make('Distribución personalizada')
                                    ->description('Elige quiénes participan y cómo se reparte el gasto. La suma debe coincidir con el monto del gasto.')
                                    ->visible(fn (Get $get): bool => static::isManualDistribution($get('distribution_type')))
                                    ->contained(false)
                                    ->compact()
                                    ->columns(1)
                                    ->schema([
                                        Hidden::make('manual_distribution')
                                            ->default([])
                                            ->dehydrated(),
                                        View::make('filament.admin.expenses.custom-distribution')
                                            ->viewData(fn (Get $get, string $operation, ?Expense $record): array => [
                                                'members' => static::customDistributionMembers(),
                                                'methods' => static::customDistributionMethods(),
                                                'amount' => ChileanNumber::normalize($get('amount')),
                                                'rows' => is_array($get('manual_distribution')) ? $get('manual_distribution') : [],
                                                'editable' => in_array($operation, ['create', 'edit'], true)
                                                    && ($operation === 'create' || $record?->status === ExpenseStatus::Registered),
                                            ]),
                                    ]), Section::make('Información adicional')
                                    ->description('Opcional. Información para la administración.')
                                    ->contained(false)
                                    ->compact()
                                    ->columns(['default' => 1, 'md' => 2])
                                    ->schema([
                                        Textarea::make('description')
                                            ->label('Descripción')
                                            ->rows(2)
                                            ->disabled(fn (?Expense $record): bool => $record?->status === ExpenseStatus::Distributed)
                                            ->maxLength(500),
                                        Textarea::make('notes')
                                            ->label('Notas')
                                            ->rows(2),
                                    ]),
                                Section::make('Documentos y comprobantes')
                                    ->description(fn (string $operation): ?string => $operation === 'view' ? null : 'Opcional. PDF, JPG, PNG o WEBP · Máximo 10 MB por archivo. Selecciona un tipo para cada archivo.')
                                    ->contained(false)
                                    ->compact()
                                    ->schema(fn (string $operation, ?Expense $record): array => $operation === 'create'
                                        ? [
                                            ...ExpenseAttachments::fields(),
                                            ...array_map(fn ($field) => $field->getName() === 'receipt_preview'
                                                ? $field
                                                : $field->hidden()->dehydratedWhenHidden(), FinancialReceipt::fields()),
                                        ]
                                        : [
                                            ...($operation === 'edit' && static::canEdit($record) ? ExpenseAttachments::fields() : []),
                                            View::make('filament.admin.expenses.documents-manager')
                                                ->viewData(fn ($livewire): array => [
                                                    'expense' => $record,
                                                    'readOnly' => $operation === 'view',
                                                    'existingOnly' => static::canEdit($record),
                                                    'documentRevision' => $livewire->documentRevision ?? 0,
                                                ]),
                                        ]),
                                Section::make('Estado')
                                    ->visibleOn('edit')
                                    ->contained(false)
                                    ->compact()
                                    ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                                    ->schema([
                                        Placeholder::make('status')
                                            ->label('Estado')
                                            ->content(fn (?Expense $record): string => match ($record?->status) {
                                                ExpenseStatus::Registered => 'Registrado',
                                                ExpenseStatus::Distributed => 'Distribuido',
                                                ExpenseStatus::Paid => 'Pagado',
                                                ExpenseStatus::Cancelled => 'Cancelado',
                                                default => '—',
                                            })
                                            ->dehydrated(false),
                                        Placeholder::make('funded_amount')
                                            ->label('Pagado desde caja')
                                            ->content(fn (?Expense $record): string => '$'.number_format((float) $record?->funded_amount, 0, ',', '.'))
                                            ->dehydrated(false),
                                    ]),
                            ]),
                        View::make('filament.admin.expenses.registration-guide')
                            ->viewData(fn (Get $get, string $operation, ?Expense $record): array => [
                                'distribution' => $get('distribution_type'),
                                'distributionOptions' => ExpenseDistributionType::availableOptions(),
                                'isRecurring' => (bool) $get('is_recurring'),
                                'operation' => $operation,
                                'attachmentsSavedWithExpense' => $record && static::canEdit($record),
                            ]),
                    ]),
            ]);
    }

    public static function isManualDistribution(mixed $type): bool
    {
        return in_array($type, [ExpenseDistributionType::Manual, ExpenseDistributionType::Manual->value], true);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function assertManualDistributionTotal(array $data): void
    {
        if (! static::isManualDistribution($data['distribution_type'] ?? null)) {
            return;
        }

        try {
            app(ExpenseDistributionService::class)->assertManualDistributionTotal(
                (string) ($data['amount'] ?? 0),
                $data['manual_distribution'] ?? [],
            );
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages([
                'data.manual_distribution' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return array{expected: float, assigned: float, difference: float}
     */
    public static function manualDistributionTotals(Get $get): array
    {
        $expected = (float) ChileanNumber::normalize($get('amount'));
        $assigned = 0.0;
        $rows = $get('manual_distribution');

        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $assigned += (float) ChileanNumber::normalize($row['amount'] ?? null);
            }
        }

        return [
            'expected' => round($expected, 2),
            'assigned' => round($assigned, 2),
            'difference' => round($expected - $assigned, 2),
        ];
    }

    public static function manualDistributionBalanceText(Get $get): string
    {
        if (! static::isManualDistribution($get('distribution_type'))) {
            return '';
        }

        $totals = static::manualDistributionTotals($get);
        $assigned = static::formatMoney($totals['assigned']);
        $expected = static::formatMoney($totals['expected']);
        $difference = $totals['difference'];
        $rows = is_array($get('manual_distribution')) ? $get('manual_distribution') : [];

        if ($rows === []) {
            return 'Distribución personalizada pendiente: configura los socios y el reparto.';
        }

        if (abs($difference) < 0.005) {
            return 'Suma asignada: '.$assigned.' · Coincide con el gasto ('.$expected.').';
        }

        if ($difference > 0) {
            return 'Suma asignada: '.$assigned.' · Faltan '.static::formatMoney($difference).' para igualar '.$expected.'.';
        }

        return 'Suma asignada: '.$assigned.' · Excede '.$expected.' en '.static::formatMoney(abs($difference)).'.';
    }

    /**
     * @return array<int, array{id:int,name:string,rut:?string,shares:string,area:string}>
     */
    public static function customDistributionMembers(): array
    {
        $hectaresByOwner = DB::table('lote_propietario')
            ->join('lotes', 'lotes.id', '=', 'lote_propietario.lote_id')
            ->join('propietarios', 'propietarios.id', '=', 'lote_propietario.propietario_id')
            ->selectRaw('lote_propietario.propietario_id, COALESCE(SUM(lotes.metros_cuadrados), 0) / 10000 as total_hectares')
            ->where('lote_propietario.status', 'active')
            ->where('propietarios.status', PropietarioStatus::Active->value)
            ->groupBy('lote_propietario.propietario_id')
            ->pluck('total_hectares', 'propietario_id');

        return Propietario::query()
            ->active()
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get()
            ->map(function (Propietario $propietario) use ($hectaresByOwner): array {
                $totals = $propietario->shareTotals();

                return [
                    'id' => $propietario->id,
                    'name' => $propietario->nombre_completo,
                    'rut' => $propietario->rut,
                    'shares' => $totals['quantity'],
                    'area' => $totals['square_meters'],
                    'hectares' => (string) ($hectaresByOwner[$propietario->id] ?? 0),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function customDistributionMethods(): array
    {
        $settings = CommunitySetting::current();
        $methods = ['equal' => 'Partes iguales'];

        if ($settings->usesLots()) {
            $methods['hectares'] = 'Proporcional por hectáreas';
        }

        if ($settings->usesShares()) {
            $methods['shares'] = 'Proporcional por acciones';
            $methods['area'] = 'Proporcional por superficie equivalente';
        }

        $methods['manual'] = 'Montos manuales';

        return $methods;
    }

    public static function manualDistributionBalanceColor(Get $get): string
    {
        $difference = static::manualDistributionTotals($get)['difference'];

        if (abs($difference) < 0.005) {
            return 'success';
        }

        return $difference > 0 ? 'warning' : 'danger';
    }

    protected static function formatMoney(float $value): string
    {
        return '$'.ChileanNumber::format((string) round($value, 2));
    }

    public static function exportExpensesCsv(Builder $query): StreamedResponse
    {
        $fileName = sprintf('gastos-%s.csv', now()->format('Ymd-His'));

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');

            if (! $handle) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");

            $headers = [
                'ID', 'Titulo', 'Categoria', 'Proveedor', 'Monto', 'Fecha gasto', 'Vencimiento',
                'Mensual', 'Distribucion', 'Estado', 'Pagado desde caja', 'Saldo por pagar',
                'Pagado el', 'Distribuido el', 'Cobros generados', 'Descripcion', 'Notas',
            ];
            fputcsv($handle, $headers, ';', '"', '');

            foreach ($query->lazy(200) as $expense) {
                if (! $expense instanceof Expense) {
                    continue;
                }

                $row = [
                    $expense->id,
                    $expense->title,
                    $expense->category?->name ?? '',
                    $expense->supplier?->name ?? '',
                    number_format((float) $expense->amount, 2, ',', ''),
                    optional($expense->expense_date)->format('d/m/Y') ?? '',
                    optional($expense->due_date)->format('d/m/Y') ?? '',
                    $expense->is_recurring ? 'Sí' : 'No',
                    $expense->distribution_type?->getLabel() ?? '',
                    $expense->status?->getLabel() ?? '',
                    number_format((float) $expense->funded_amount, 2, ',', ''),
                    number_format(max(0, round((float) $expense->amount - (float) $expense->funded_amount, 2)), 2, ',', ''),
                    optional($expense->paid_at)->format('d/m/Y H:i') ?? '',
                    optional($expense->distributed_at)->format('d/m/Y H:i') ?? '',
                    (string) ($expense->charges_count ?? $expense->charges()->count()),
                    $expense->description ?? '',
                    $expense->notes ?? '',
                ];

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

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['category', 'supplier'])->withCount(['charges', 'children']))
            ->defaultSort('expense_date', 'desc')
            ->columns(AdminTableColumns::contentSized([
                TextColumn::make('title')
                    ->label('Gasto')
                    ->toggleable()
                    ->searchable()
                    ->sortable()
                    ->description(fn (Expense $record): ?string => $record->category?->name)
                    ->icon(fn (Expense $record): ?string => $record->is_recurring ? 'heroicon-m-arrow-path' : null)
                    ->iconColor('gray'),
                TextColumn::make('expense_date')
                    ->label('Fecha gasto')
                    ->toggleable()
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Monto')
                    ->toggleable()
                    ->money('CLP', locale: 'es_CL')
                    ->sortable()
                    ->summarize(
                        Sum::make()
                            ->money('CLP', locale: 'es_CL'),
                    ),
                TextColumn::make('distribution_type')
                    ->label('Método de distribución')
                    ->toggleable()
                    ->sortable()
                    ->formatStateUsing(fn (ExpenseDistributionType|string|null $state): string => match ($state instanceof ExpenseDistributionType ? $state : ExpenseDistributionType::from((string) $state)) {
                        ExpenseDistributionType::EqualByPartner => 'Partes iguales',
                        ExpenseDistributionType::ProportionalByHectares => 'Por hectáreas',
                        ExpenseDistributionType::Manual => 'Personalizada',
                        ExpenseDistributionType::ProportionalByShares => 'Por acciones',
                        ExpenseDistributionType::ProportionalByEquivalentArea => 'Por superficie equivalente',
                    }),
                TextColumn::make('distribution_state')
                    ->label('Estado de distribución')
                    ->toggleable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw('CASE WHEN expenses.status = ? THEN 3 WHEN expenses.status IN (?, ?) THEN 2 WHEN DATE(expenses.expense_date) > ? THEN 1 ELSE 0 END '.($direction === 'desc' ? 'desc' : 'asc'), [
                            ExpenseStatus::Cancelled->value,
                            ExpenseStatus::Distributed->value,
                            ExpenseStatus::Paid->value,
                            today()->toDateString(),
                        ])
                        ->orderBy('expenses.id', $direction === 'desc' ? 'desc' : 'asc'))
                    ->badge()
                    ->state(fn (Expense $record): string => match (true) {
                        $record->status === ExpenseStatus::Cancelled => 'cancelled',
                        in_array($record->status, [ExpenseStatus::Distributed, ExpenseStatus::Paid], true) => 'distributed',
                        $record->expense_date->gt(today()) => 'scheduled',
                        default => 'pending',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'cancelled' => 'Cancelado',
                        'distributed' => 'Distribuido',
                        'scheduled' => 'Programado',
                        default => 'Por distribuir',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'cancelled' => 'danger',
                        'distributed' => 'success',
                        'scheduled' => 'gray',
                        default => 'warning',
                    }),
                TextColumn::make('charges_count')
                    ->label('Cobros generados')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('charges_count', $direction))
                    ->formatStateUsing(fn ($state): string => $state > 0 ? "{$state} cobros" : 'Sin cobros')
                    ->toggleable(isToggledHiddenByDefault: false),
                TextColumn::make('payment_state')
                    ->label('Estado de pago')
                    ->toggleable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw('CASE WHEN expenses.status = ? THEN 0 WHEN ROUND(expenses.funded_amount, 2) >= ROUND(expenses.amount, 2) - 0.004 THEN 4 WHEN ROUND(expenses.funded_amount, 2) > 0 THEN 3 WHEN expenses.status = ? AND DATE(expenses.expense_date) > ? THEN 1 ELSE 2 END '.($direction === 'desc' ? 'desc' : 'asc'), [
                            ExpenseStatus::Cancelled->value,
                            ExpenseStatus::Registered->value,
                            today()->toDateString(),
                        ])
                        ->orderBy('expenses.id', $direction === 'desc' ? 'desc' : 'asc'))
                    ->badge()
                    ->state(function (Expense $record): string {
                        if ($record->status === ExpenseStatus::Cancelled) {
                            return 'cancelled';
                        }

                        $amount = round((float) $record->amount, 2);
                        $funded = round((float) $record->funded_amount, 2);

                        if ($funded >= $amount - 0.004) {
                            return 'paid';
                        }

                        if ($funded > 0) {
                            return 'partial';
                        }

                        if ($record->status === ExpenseStatus::Registered && $record->expense_date->gt(today())) {
                            return 'not_due';
                        }

                        return 'pending';
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'cancelled' => 'Cancelado',
                        'paid' => 'Pagado',
                        'partial' => 'Parcial',
                        'not_due' => 'No exigible',
                        default => 'Pendiente',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'cancelled', 'not_due' => 'gray',
                        'paid' => 'success',
                        'partial' => 'info',
                        default => 'warning',
                    })
                    ->description(function (Expense $record): ?string {
                        if ($record->status === ExpenseStatus::Cancelled) {
                            return null;
                        }

                        $amount = round((float) $record->amount, 2);
                        $funded = round((float) $record->funded_amount, 2);
                        $balance = round($amount - $funded, 2);

                        if ($funded <= 0 || $balance <= 0.004) {
                            return null;
                        }

                        return 'Saldo $'.number_format($balance, 0, ',', '.');
                    }),
                TextColumn::make('supplier.name')
                    ->label('Proveedor')
                    ->placeholder('Sin proveedor')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('due_date')
                    ->label('Vencimiento')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('funded_amount')
                    ->label('Pagado desde caja')
                    ->money('CLP', locale: 'es_CL')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('paid_at')
                    ->label('Pagado el')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('distributed_at')
                    ->label('Distribuido el')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Creado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ]))
            ->filters([
                SelectFilter::make('expense_category_id')
                    ->label('Categoría')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('distribution_state')
                    ->label('Estado de distribución')
                    ->options([
                        'distributed' => 'Distribuidos',
                        'pending' => 'Por distribuir',
                        'scheduled' => 'Programados',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'distributed' => $query->whereIn('status', [
                                ExpenseStatus::Distributed->value,
                                ExpenseStatus::Paid->value,
                            ]),
                            'pending' => $query
                                ->where('status', ExpenseStatus::Registered->value)
                                ->whereDate('expense_date', '<=', today()),
                            'scheduled' => $query
                                ->where('status', ExpenseStatus::Registered->value)
                                ->whereDate('expense_date', '>', today()),
                            default => $query,
                        };
                    }),
                SelectFilter::make('payment_state')
                    ->label('Estado de pago')
                    ->options([
                        'paid' => 'Pagados',
                        'partial' => 'Parciales',
                        'pending' => 'Pendientes',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'paid' => $query->where(function (Builder $query): Builder {
                                $query->where('status', ExpenseStatus::Paid->value)
                                    ->orWhereRaw('funded_amount >= amount');
                            }),
                            'partial' => $query
                                ->where('status', '!=', ExpenseStatus::Cancelled->value)
                                ->whereRaw('funded_amount > 0')
                                ->whereRaw('funded_amount < amount'),
                            'pending' => $query
                                ->whereRaw('funded_amount <= 0')
                                ->whereIn('status', [
                                    ExpenseStatus::Registered->value,
                                    ExpenseStatus::Distributed->value,
                                ]),
                            default => $query,
                        };
                    }),
                SelectFilter::make('status')
                    ->label('Estado')
                    ->multiple()
                    ->options([
                        ExpenseStatus::Registered->value => 'Registrado',
                        ExpenseStatus::Distributed->value => 'Distribuido',
                        ExpenseStatus::Paid->value => 'Pagado',
                        ExpenseStatus::Cancelled->value => 'Cancelado',
                    ]),
                SelectFilter::make('distribution_type')
                    ->label('Distribución')
                    ->multiple()
                    ->options([
                        ExpenseDistributionType::EqualByPartner->value => 'Partes iguales entre propietarios',
                        ExpenseDistributionType::ProportionalByHectares->value => 'Proporcional por hectáreas',
                        ExpenseDistributionType::ProportionalByShares->value => 'Proporcional por acciones',
                        ExpenseDistributionType::ProportionalByEquivalentArea->value => 'Proporcional por superficie equivalente',
                        ExpenseDistributionType::Manual->value => 'Personalizada',
                    ]),
                Filter::make('expense_date_range')
                    ->label('Rango fecha gasto')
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
                                fn (Builder $query): Builder => $query->whereDate('expense_date', '>=', $from),
                            )
                            ->when(
                                $until,
                                fn (Builder $query): Builder => $query->whereDate('expense_date', '<=', $until),
                            );
                    }),
                Filter::make('last_month_expenses')
                    ->label('Gastos del mes pasado')
                    ->query(function (Builder $query): Builder {
                        $lastMonthStart = now()->subMonthNoOverflow()->startOfMonth();
                        $lastMonthEnd = now()->subMonthNoOverflow()->endOfMonth();

                        return $query->whereBetween('expense_date', [$lastMonthStart, $lastMonthEnd]);
                    }),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    Action::make('cancel_future_instances')
                        ->label('Cancelar futuras')
                        ->color('danger')
                        ->authorize(fn (): bool => static::canAccess())
                        ->visible(fn (Expense $record): bool => static::canAccess() && $record->is_recurring && $record->parent_expense_id === null && $record->children_count > 0)
                        ->requiresConfirmation()
                        ->modalDescription('Se cancelarán solo las instancias registradas de esta serie.')
                        ->action(function (Expense $record): void {
                            try {
                                app(RecurringExpenseService::class)->cancelFutureInstances($record);
                                Notification::make()->title('Instancias futuras canceladas')->success()->send();
                            } catch (\DomainException $exception) {
                                Notification::make()->title('No se pudo cancelar')->body($exception->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('edit_future_instances')
                        ->label('Editar futuras')
                        ->authorize(fn (): bool => static::canAccess())
                        ->visible(fn (Expense $record): bool => static::canAccess() && $record->is_recurring && $record->parent_expense_id === null && $record->children_count > 0)
                        ->requiresConfirmation()
                        ->modalDescription('Se actualizarán solo las instancias registradas. El vencimiento indicado se aplicará a todas ellas.')
                        ->schema([
                            ChileanNumberInput::make('amount')->label('Monto')->required()->minValue(1)->default(fn (Expense $record): string => $record->amount),
                            DatePicker::make('due_date')->label('Vencimiento común')->required(),
                            Textarea::make('notes')->label('Notas')->maxLength(2000)->default(fn (Expense $record): ?string => $record->notes),
                        ])
                        ->action(function (Expense $record, array $data): void {
                            try {
                                app(RecurringExpenseService::class)->updateFutureInstances($record, $data);
                                Notification::make()->title('Instancias futuras actualizadas')->success()->send();
                            } catch (\DomainException $exception) {
                                Notification::make()->title('No se pudo actualizar')->body($exception->getMessage())->danger()->send();
                            }
                        }),
                    Action::make('duplicate_expense')
                        ->label('Duplicar gasto')
                        ->icon('heroicon-o-document-duplicate')
                        ->color('gray')
                        ->authorize(fn (): bool => static::canAccess())
                        ->modalHeading('Duplicar gasto')
                        ->modalDescription('Crea un nuevo gasto en estado registrado copiando este registro.')
                        ->modalSubmitActionLabel('Duplicar')
                        ->requiresConfirmation()
                        ->form([
                            DatePicker::make('expense_date')
                                ->label('Nueva fecha de gasto')
                                ->required()
                                ->native(false)
                                ->displayFormat('d/m/Y')
                                ->default(fn (Expense $record): string => Carbon::parse($record->expense_date)->addMonthNoOverflow()->toDateString()),
                            DatePicker::make('due_date')
                                ->label('Nueva fecha de vencimiento')
                                ->native(false)
                                ->displayFormat('d/m/Y')
                                ->default(fn (Expense $record): ?string => $record->due_date
                                    ? Carbon::parse($record->due_date)->addMonthNoOverflow()->toDateString()
                                    : null)
                                ->afterOrEqual('expense_date'),
                            ChileanNumberInput::make('amount')
                                ->label('Monto')
                                ->required()
                                ->minValue(1)
                                ->prefix('$')
                                ->default(fn (Expense $record): float => (float) $record->amount),
                        ])
                        ->action(function (Expense $record, array $data): void {
                            try {
                                static::duplicateExpense($record, $data);

                                Notification::make()
                                    ->title('Gasto duplicado exitosamente')
                                    ->success()
                                    ->send();
                            } catch (\Throwable $exception) {
                                Notification::make()
                                    ->title('No se pudo duplicar el gasto')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('distribute_expense')
                        ->label('Distribuir gasto')
                        ->icon('heroicon-o-calculator')
                        ->color('success')
                        ->authorize(fn (): bool => static::canAccess())
                        ->visible(fn (Expense $record): bool => $record->status === ExpenseStatus::Registered
                            && (! $record->historical_distribution_blocked || auth()->user()?->hasRole('super_admin')))
                        ->modalHeading('Distribuir gasto entre propietarios')
                        ->modalDescription(fn (Expense $record): string => $record->historical_distribution_blocked
                            ? 'Este gasto proviene de una importación histórica y requiere distribución autorizada: se usarán participaciones y datos vigentes como reconstrucción aproximada, no historia verificada.'
                            : 'Se generarán cobros automáticos para este gasto de $'.number_format((float) $record->amount, 0, ',', '.')." según el método de distribución configurado: {$record->distribution_type->getLabel()}.")
                        ->modalSubmitActionLabel('Distribuir y generar cobros')
                        ->requiresConfirmation()
                        ->action(function (Expense $record): void {
                            try {
                                if ($record->historical_distribution_blocked) {
                                    app(FinancialExpenseImportService::class)
                                        ->distributeRegisteredExpense($record, auth()->user(), true);
                                    $count = $record->charges()->count();
                                    Notification::make()
                                        ->title('Gasto distribuido exitosamente')
                                        ->body("Se generaron {$count} cobros como reconstrucción aproximada con datos vigentes.")
                                        ->success()
                                        ->send();

                                    return;
                                }
                                $service = app(ChargeGenerationService::class);
                                $charges = $service->generateChargesFromExpense($record);

                                Notification::make()
                                    ->title('Gasto distribuido exitosamente')
                                    ->body("Se generaron {$charges->count()} cobros para los propietarios activos.")
                                    ->success()
                                    ->send();
                            } catch (\DomainException $exception) {
                                Notification::make()
                                    ->title('No se pudo distribuir el gasto')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            } catch (\Throwable $exception) {
                                Notification::make()
                                    ->title('Error inesperado al distribuir')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    Action::make('register_funding_payment')
                        ->label('Registrar pago de gasto')
                        ->icon('heroicon-o-banknotes')
                        ->color('primary')
                        ->authorize(fn (): bool => static::canAccess())
                        ->visible(fn (Expense $record): bool => $record->status === ExpenseStatus::Distributed)
                        ->modalHeading('Registrar pago desde caja')
                        ->modalDescription(function (Expense $record): string {
                            $pending = max(0, round((float) $record->amount - (float) $record->funded_amount, 2));
                            $availableCash = app(CashBalanceService::class)->getAvailableCash();

                            return 'Saldo pendiente: $'.number_format($pending, 0, ',', '.').' | Caja disponible: $'.number_format($availableCash, 0, ',', '.');
                        })
                        ->modalSubmitActionLabel('Registrar pago')
                        ->requiresConfirmation()
                        ->modalWidth('5xl')
                        ->form([
                            Section::make()
                                ->compact()
                                ->divided()
                                ->schema([
                                    Section::make('Datos del egreso')
                                        ->contained(false)
                                        ->compact()
                                        ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                                        ->schema([
                                            ChileanNumberInput::make('amount')
                                                ->label('Monto a pagar desde caja')
                                                ->live(onBlur: true)
                                                ->required()
                                                ->minValue(0.01)
                                                ->prefix('$'),
                                            Callout::make('Validación de caja')
                                                ->key('cash_projection_alert')
                                                ->status(fn (callable $get): ?string => app(CashBalanceService::class)->getProjectedCashAfterFunding((float) ($get('amount') ?? 0)) < 0 ? 'warning' : null)
                                                ->description(function (callable $get): string {
                                                    $amount = round((float) ($get('amount') ?? 0), 2);
                                                    $projectedCash = app(CashBalanceService::class)->getProjectedCashAfterFunding($amount);

                                                    if ($amount <= 0) {
                                                        return 'Ingrese un monto para ver la proyección de caja.';
                                                    }

                                                    if ($projectedCash < 0) {
                                                        return 'ALERTA: La caja proyectada quedará negativa en $'.number_format(abs($projectedCash), 0, ',', '.').'.';
                                                    }

                                                    return 'Caja proyectada después del pago: $'.number_format($projectedCash, 0, ',', '.').'.';
                                                }),
                                            Checkbox::make('confirm_negative_cash')
                                                ->label('Estoy seguro de continuar aunque la caja quede negativa')
                                                ->inline(false)
                                                ->accepted(fn (callable $get): bool => app(CashBalanceService::class)->getProjectedCashAfterFunding((float) ($get('amount') ?? 0)) < 0)
                                                ->visible(fn (callable $get): bool => app(CashBalanceService::class)->getProjectedCashAfterFunding((float) ($get('amount') ?? 0)) < 0)
                                                ->validationMessages([
                                                    'accepted' => 'Debe confirmar explícitamente para registrar un pago que deja caja negativa.',
                                                ]),
                                        ]),
                                    Section::make('Comprobante (opcional)')
                                        ->contained(false)
                                        ->compact()
                                        ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                                        ->schema(FinancialReceipt::fields()),
                                ]),
                        ])
                        ->action(function (Expense $record, array $data): void {
                            try {
                                $amount = (float) ($data['amount'] ?? 0);
                                $projectedCash = app(CashBalanceService::class)->getProjectedCashAfterFunding($amount);
                                $allowNegativeCash = (bool) ($data['confirm_negative_cash'] ?? false);

                                if ($projectedCash < 0 && ! $allowNegativeCash) {
                                    throw ValidationException::withMessages([
                                        'confirm_negative_cash' => 'La caja quedará negativa. Debe confirmar para continuar.',
                                    ]);
                                }

                                $payment = app(ExpenseFundingPaymentService::class)->register(
                                    expense: $record,
                                    amount: $amount,
                                    paymentDate: now()->toDateString(),
                                    notes: 'Registro desde acción rápida de gasto',
                                    allowNegativeCash: $allowNegativeCash,
                                );

                                if (! FinancialReceipt::attach($payment, $data)) {
                                    return;
                                }

                                $updated = $record->fresh();

                                $remaining = max(0, round((float) $updated->amount - (float) $updated->funded_amount, 2));
                                $cashAfter = app(CashBalanceService::class)->getAvailableCash();

                                Notification::make()
                                    ->title('Recaudacion registrado desde caja')
                                    ->body('Pagado acumulado: $'.number_format((float) $updated->funded_amount, 0, ',', '.').'. Saldo pendiente: $'.number_format($remaining, 0, ',', '.').'. Caja disponible actual: $'.number_format($cashAfter, 0, ',', '.').'.')
                                    ->success()
                                    ->send();
                            } catch (ValidationException $exception) {
                                throw $exception;
                            } catch (\DomainException $exception) {
                                Notification::make()
                                    ->title('No se pudo registrar el pago')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    static::reverseDistributionAction(),
                    Action::make('manage_distributed_expense')
                        ->label('Gestionar gasto')
                        ->icon('heroicon-o-cog-6-tooth')
                        ->authorize(fn (Expense $record): bool => static::canView($record))
                        ->visible(fn (Expense $record): bool => $record->status === ExpenseStatus::Distributed)
                        ->url(fn (Expense $record): string => static::getUrl('edit', ['record' => $record])),
                    EditAction::make()
                        ->visible(fn (Expense $record): bool => static::canEdit($record)),
                    Action::make('cancel_expense')
                        ->label('Cancelar gasto')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn (Expense $record): bool => $record->status === ExpenseStatus::Registered)
                        ->action(function (Expense $record): void {
                            $record->update([
                                'status' => ExpenseStatus::Cancelled,
                            ]);
                        }),
                    DeleteAction::make()
                        ->requiresConfirmation()
                        ->visible(fn (Expense $record): bool => $record->status === ExpenseStatus::Registered),
                ]),
            ])
            ->checkIfRecordIsSelectableUsing(
                fn (Expense $record): bool => in_array($record->status, [
                    ExpenseStatus::Registered,
                    ExpenseStatus::Distributed,
                    ExpenseStatus::Paid,
                    ExpenseStatus::Cancelled,
                ], true),
            )
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('duplicate_selected_expenses')
                        ->label('Duplicar seleccionados')
                        ->icon('heroicon-o-squares-plus')
                        ->color('gray')
                        ->authorize(fn (): bool => static::canAccess())
                        ->modalHeading('Duplicar gastos seleccionados')
                        ->modalSubmitActionLabel('Duplicar gastos')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->form([
                            DatePicker::make('target_month')
                                ->label('Mes/Año destino')
                                ->required()
                                ->native(false)
                                ->displayFormat('m/Y')
                                ->default(now()->addMonthNoOverflow()->startOfMonth()->toDateString()),
                            Radio::make('amount_mode')
                                ->label('Ajuste de montos')
                                ->required()
                                ->default('keep')
                                ->options([
                                    'keep' => 'Mantener montos',
                                    'percentage' => 'Ajustar todos al mismo porcentaje',
                                ])
                                ->inline(false),
                            TextInput::make('percentage_adjustment')
                                ->label('Porcentaje de ajuste (%)')
                                ->numeric()
                                ->default(0)
                                ->visible(fn (callable $get): bool => $get('amount_mode') === 'percentage')
                                ->required(fn (callable $get): bool => $get('amount_mode') === 'percentage'),
                            Placeholder::make('preview')
                                ->label('Preview')
                                ->content(function (array $data, EloquentCollection $records): string {
                                    $targetMonth = isset($data['target_month'])
                                        ? Carbon::parse((string) $data['target_month'])
                                        : now()->addMonthNoOverflow()->startOfMonth();

                                    return sprintf(
                                        'Se crearán %d gastos nuevos para %s.',
                                        $records->count(),
                                        $targetMonth->translatedFormat('m/Y'),
                                    );
                                }),
                        ])
                        ->action(function (EloquentCollection $records, array $data): void {
                            try {
                                $result = static::duplicateExpensesForMonth($records, $data);

                                if ($result['warnings'] > 0) {
                                    Notification::make()
                                        ->title('Advertencia de posibles duplicados')
                                        ->body(sprintf(
                                            'Se detectaron %d posibles duplicados por título en el mes destino. No se bloqueó la duplicación.',
                                            $result['warnings'],
                                        ))
                                        ->warning()
                                        ->send();
                                }

                                Notification::make()
                                    ->title(sprintf('%d gastos duplicados exitosamente', $result['created']))
                                    ->success()
                                    ->send();
                            } catch (\Throwable $exception) {
                                Notification::make()
                                    ->title('No se pudieron duplicar los gastos seleccionados')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    BulkAction::make('distribute_selected_expenses')
                        ->label('Distribuir seleccionados')
                        ->icon('heroicon-o-calculator')
                        ->color('success')
                        ->authorize(fn (): bool => static::canAccess())
                        ->modalHeading('Distribuir gastos seleccionados entre propietarios')
                        ->modalDescription('Se generarán cobros solo para los gastos registrados, según su método de distribución. Los gastos históricos importados se distribuirán por la vía autorizada del super administrador, como reconstrucción aproximada con datos vigentes; los demás se omitirán.')
                        ->modalSubmitActionLabel('Distribuir y generar cobros')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (EloquentCollection $records): void {
                            $actor = auth()->user();

                            static::processRegisteredExpenses(
                                $records,
                                function (Expense $record) use ($actor) {
                                    if ($record->historical_distribution_blocked) {
                                        if (! $actor?->hasRole('super_admin')) {
                                            throw new \DomainException('Requiere distribución histórica autorizada por un super administrador.');
                                        }

                                        app(FinancialExpenseImportService::class)
                                            ->distributeRegisteredExpense($record, $actor, true);

                                        return $record->charges()->count();
                                    }

                                    return app(ChargeGenerationService::class)->generateChargesFromExpense($record);
                                },
                                'distribuidos',
                            );
                        }),
                    BulkAction::make('cancel_selected_expenses')
                        ->label('Cancelar seleccionados')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->authorize(fn (): bool => static::canAccess())
                        ->modalDescription('Se cancelarán solo los gastos registrados. Los demás se omitirán.')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (EloquentCollection $records): void {
                            static::processRegisteredExpenses(
                                $records,
                                fn (Expense $record): bool => $record->update(['status' => ExpenseStatus::Cancelled]),
                                'cancelados',
                            );
                        }),
                    BulkAction::make('reverse_selected_distributions')
                        ->label('Revocar distribuciones')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('danger')
                        ->authorize(fn (): bool => static::canAccess())
                        ->modalHeading('Revocar distribuciones de gastos seleccionados')
                        ->modalDescription('Se retirarán los cobros pendientes y los gastos volverán a Registrado para corregirlos o eliminarlos. No se permite si el gasto tiene pagos, egresos de caja, consolidaciones o pertenece a un período cerrado. Como super administrador, los cobros importados se retiran como corrección histórica auditada y queda registro en las notas del gasto; los demás gastos se omitirán.')
                        ->modalSubmitActionLabel('Revocar distribuciones')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (EloquentCollection $records): void {
                            $forceHistorical = auth()->user()?->hasRole('super_admin') ?? false;

                            static::processExpensesWithStatus(
                                $records,
                                fn (Expense $record) => app(ExpenseDistributionReversalService::class)
                                    ->reverseDistribution($record, auth()->id(), $forceHistorical),
                                'revertidos',
                                ExpenseStatus::Distributed,
                            );
                        }),
                    DeleteBulkAction::make('delete_selected_expenses')
                        ->label('Eliminar seleccionados')
                        ->authorize(fn (): bool => static::canAccess())
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->authorizeIndividualRecords(fn (Expense $record): bool => static::canDelete($record))
                        ->missingBulkAuthorizationFailureNotificationMessage('Se omitieron los gastos que no están registrados o no tiene permiso para eliminar.'),
                ]),
            ]);
    }

    public static function reverseDistributionAction(): Action
    {
        return Action::make('reverse_distribution')
            ->label('Revocar distribución')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->authorize(fn (Expense $record): bool => static::canAccess() && $record->fresh()?->status === ExpenseStatus::Distributed)
            ->visible(fn (Expense $record): bool => static::canAccess() && $record->status === ExpenseStatus::Distributed)
            ->requiresConfirmation()
            ->modalHeading('Revertir distribución del gasto')
            ->modalDescription(function (Expense $record): string {
                $base = 'Se eliminarán todos los cobros de este gasto y volverá a Registrado para corregirlo o eliminarlo. No se permite si tiene pagos, egresos de caja, consolidaciones o pertenece a un período cerrado.';

                return auth()->user()?->hasRole('super_admin')
                    ? $base.' Como super administrador, los cobros importados se retiran como corrección histórica auditada y queda registro en las notas del gasto.'
                    : $base;
            })
            ->modalSubmitActionLabel('Revocar distribución')
            ->action(function (Expense $record): void {
                abort_unless(static::canAccess(), 403);
                $forceHistorical = auth()->user()?->hasRole('super_admin') ?? false;
                try {
                    app(ExpenseDistributionReversalService::class)->reverseDistribution($record, auth()->id(), $forceHistorical);
                    Notification::make()->title('Distribución revertida')->body('El gasto está registrado y puede corregirse o eliminarse.')->success()->send();
                } catch (\DomainException $exception) {
                    Notification::make()->title('No se pudo revertir la distribución')->body($exception->getMessage())->danger()->send();
                }
            });
    }

    protected static function processRegisteredExpenses(EloquentCollection $records, callable $process, string $resultLabel): void
    {
        static::processExpensesWithStatus($records, $process, $resultLabel, ExpenseStatus::Registered);
    }

    protected static function processExpensesWithStatus(EloquentCollection $records, callable $process, string $resultLabel, ExpenseStatus $requiredStatus): void
    {
        $requiredLabel = match ($requiredStatus) {
            ExpenseStatus::Registered => 'registrados',
            ExpenseStatus::Distributed => 'distribuidos',
            default => $requiredStatus->value,
        };
        $processed = 0;
        $omitted = [];

        foreach ($records as $record) {
            try {
                DB::transaction(function () use ($record, $process, $requiredStatus, $requiredLabel): void {
                    $record = Expense::query()->lockForUpdate()->findOrFail($record->getKey());

                    if ($record->status !== $requiredStatus) {
                        throw new \DomainException("Estado {$record->status->value}: solo se permiten gastos {$requiredLabel}.");
                    }

                    if ($process($record) === false) {
                        throw new \DomainException('No se pudo actualizar el gasto.');
                    }
                });

                $processed++;
            } catch (\Throwable $exception) {
                $omitted[] = "#{$record->getKey()} {$record->title}: {$exception->getMessage()}";
            }
        }

        Notification::make()
            ->title("{$processed} gastos {$resultLabel}; ".count($omitted).' omitidos')
            ->body($omitted ? implode("\n", $omitted) : 'Todos los gastos seleccionados fueron procesados.')
            ->status($omitted ? 'warning' : 'success')
            ->send();
    }

    /**
     * @param  array{expense_date: string, due_date?: string|null, amount: numeric-string|float|int}  $data
     */
    public static function duplicateExpense(Expense $record, array $data): Expense
    {
        return Expense::query()->create([
            'expense_category_id' => $record->expense_category_id,
            'supplier_id' => $record->supplier_id,
            'title' => $record->title,
            'description' => $record->description,
            'amount' => (float) $data['amount'],
            'expense_date' => Carbon::parse((string) $data['expense_date'])->toDateString(),
            'due_date' => isset($data['due_date']) && $data['due_date']
                ? Carbon::parse((string) $data['due_date'])->toDateString()
                : null,
            'distribution_type' => $record->distribution_type,
            'status' => ExpenseStatus::Registered,
            'created_by' => auth()->id(),
            'notes' => $record->notes,
        ]);
    }

    /**
     * @param  array{target_month: string, amount_mode: 'keep'|'percentage', percentage_adjustment?: numeric-string|float|int|null}  $data
     * @return array{created: int, warnings: int}
     */
    public static function duplicateExpensesForMonth(EloquentCollection $records, array $data): array
    {
        $targetMonth = Carbon::parse((string) $data['target_month'])->startOfMonth();
        $targetMonthEnd = $targetMonth->copy()->endOfMonth();

        $warnings = 0;
        $created = 0;

        DB::transaction(function () use ($records, $data, $targetMonth, $targetMonthEnd, &$warnings, &$created): void {
            foreach ($records as $record) {
                if (! $record instanceof Expense) {
                    continue;
                }

                $existingDuplicate = Expense::query()
                    ->where('title', $record->title)
                    ->whereBetween('expense_date', [$targetMonth, $targetMonthEnd])
                    ->exists();

                if ($existingDuplicate) {
                    $warnings++;
                }

                $expenseDate = $targetMonth->copy()->setDay(
                    min($record->expense_date->day, $targetMonth->copy()->daysInMonth),
                );

                $dueDate = null;

                if ($record->due_date) {
                    $dueDateOffset = $record->expense_date->diffInDays($record->due_date, false);
                    $dueDate = $expenseDate->copy()->addDays(max($dueDateOffset, 0))->toDateString();
                }

                $amount = (float) $record->amount;

                if (($data['amount_mode'] ?? 'keep') === 'percentage') {
                    $percentageAdjustment = (float) ($data['percentage_adjustment'] ?? 0);
                    $amount = round($amount * (1 + ($percentageAdjustment / 100)), 2);
                }

                static::duplicateExpense($record, [
                    'expense_date' => $expenseDate->toDateString(),
                    'due_date' => $dueDate,
                    'amount' => $amount,
                ]);

                $created++;
            }
        });

        return [
            'created' => $created,
            'warnings' => $warnings,
        ];
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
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
            && $record instanceof Expense
            && in_array($record->status, [ExpenseStatus::Registered, ExpenseStatus::Distributed], true)
            && (! ($record->historical_distribution_blocked && $record->status === ExpenseStatus::Registered)
                || auth()->user()?->hasRole('super_admin'));
    }

    public static function canDelete(Model $record): bool
    {
        return static::canAccess()
            && $record instanceof Expense
            && $record->status === ExpenseStatus::Registered;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExpenses::route('/'),
            'create' => CreateExpense::route('/create'),
            'view' => ViewExpense::route('/{record}'),
            'edit' => EditExpense::route('/{record}/edit'),
        ];
    }
}
