<?php

namespace App\Filament\Admin\Resources\ExpenseResource\RelationManagers;

use App\Domain\Balances\Services\CashBalanceService;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Services\ExpenseFundingPaymentService;
use App\Filament\Admin\Resources\ExpenseFundingPayments\ExpenseFundingPaymentResource;
use App\Filament\Components\DateShortcuts;
use App\Filament\Components\EnhancedDatePicker;
use App\Filament\Forms\ChileanNumberInput;
use App\Filament\Forms\FinancialReceipt;
use App\Models\ExpenseFundingPayment;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class FundingCollectionsRelationManager extends RelationManager
{
    protected static string $relationship = 'fundingCollections';

    protected static ?string $title = 'Recaudaciones de gasto (egresos)';

    protected static ?string $recordTitleAttribute = 'id';

    protected static bool $isLazy = false;

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('payment_date')
                    ->label('Fecha')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Monto egreso')
                    ->money('CLP', locale: 'es_CL')
                    ->sortable(),
                TextColumn::make('notes')
                    ->label('Notas')
                    ->limit(60)
                    ->wrap(),
                IconColumn::make('is_void')
                    ->label('Anulado')
                    ->boolean(),
                TextColumn::make('void_reason')
                    ->label('Motivo anulación')
                    ->limit(50)
                    ->placeholder('-'),
                TextColumn::make('creator.name')
                    ->label('Creado por')
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Creado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Registrar egreso')
                    ->icon('heroicon-o-arrow-trending-down')
                    ->visible(fn (): bool => $this->getOwnerRecord()->status === ExpenseStatus::Distributed)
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
                                        EnhancedDatePicker::make('payment_date')
                                            ->shortcuts(DateShortcuts::PAYMENT_DATE)
                                            ->label('Fecha de egreso')
                                            ->required()
                                            ->native(false)
                                            ->displayFormat('d/m/Y')
                                            ->default(now()->toDateString())
                                            ->maxDate(now()),
                                        ChileanNumberInput::make('amount')
                                            ->label('Monto egreso')
                                            ->live(onBlur: true)
                                            ->required()
                                            ->minValue(0.01)
                                            ->prefix('$'),
                                        Textarea::make('notes')
                                            ->label('Notas')
                                            ->rows(2),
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

                                                return 'Caja proyectada después del egreso: $'.number_format($projectedCash, 0, ',', '.').'.';
                                            }),
                                        Checkbox::make('confirm_negative_cash')
                                            ->label('Estoy seguro de continuar aunque la caja quede negativa')
                                            ->inline(false)
                                            ->accepted(fn (callable $get): bool => app(CashBalanceService::class)->getProjectedCashAfterFunding((float) ($get('amount') ?? 0)) < 0)
                                            ->visible(fn (callable $get): bool => app(CashBalanceService::class)->getProjectedCashAfterFunding((float) ($get('amount') ?? 0)) < 0)
                                            ->validationMessages([
                                                'accepted' => 'Debe confirmar explícitamente para registrar un egreso que deja caja negativa.',
                                            ]),
                                    ]),
                                Section::make('Comprobante (opcional)')
                                    ->contained(false)
                                    ->compact()
                                    ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                                    ->schema(FinancialReceipt::fields()),
                            ]),
                    ])
                    ->using(function (array $data): ExpenseFundingPayment {
                        $allowNegativeCash = (bool) ($data['confirm_negative_cash'] ?? false);

                        try {
                            $payment = app(ExpenseFundingPaymentService::class)->register(
                                expense: $this->getOwnerRecord(),
                                amount: (float) ($data['amount'] ?? 0),
                                paymentDate: (string) ($data['payment_date'] ?? now()->toDateString()),
                                notes: $data['notes'] ?? null,
                                allowNegativeCash: $allowNegativeCash,
                            );
                            if (FinancialReceipt::attach($payment, $data)) {
                                Notification::make()
                                    ->title('Egreso registrado correctamente')
                                    ->success()
                                    ->send();
                            }

                            return $payment;
                        } catch (DomainException $exception) {
                            throw ValidationException::withMessages([
                                'amount' => $exception->getMessage(),
                            ]);
                        }
                    }),
            ])
            ->recordActions([
                ExpenseFundingPaymentResource::deleteVoidedAction(),
                EditAction::make()
                    ->visible(fn (ExpenseFundingPayment $record): bool => ! $record->is_void)
                    ->form([
                        EnhancedDatePicker::make('payment_date')
                            ->shortcuts(DateShortcuts::PAYMENT_DATE)
                            ->label('Fecha de egreso')
                            ->required()
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->maxDate(now()),
                        ChileanNumberInput::make('amount')
                            ->label('Monto egreso')
                            ->live(onBlur: true)
                            ->required()
                            ->minValue(0.01)
                            ->prefix('$'),
                        Textarea::make('notes')
                            ->label('Notas')
                            ->rows(2),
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

                                return 'Caja proyectada después del egreso: $'.number_format($projectedCash, 0, ',', '.').'.';
                            }),
                        Checkbox::make('confirm_negative_cash')
                            ->label('Estoy seguro de continuar aunque la caja quede negativa')
                            ->inline(false)
                            ->accepted(fn (callable $get): bool => app(CashBalanceService::class)->getProjectedCashAfterFunding((float) ($get('amount') ?? 0)) < 0)
                            ->visible(fn (callable $get): bool => app(CashBalanceService::class)->getProjectedCashAfterFunding((float) ($get('amount') ?? 0)) < 0)
                            ->validationMessages([
                                'accepted' => 'Debe confirmar explícitamente para editar un egreso que deja caja negativa.',
                            ]),
                    ])
                    ->using(function (ExpenseFundingPayment $record, array $data): ExpenseFundingPayment {
                        $allowNegativeCash = (bool) ($data['confirm_negative_cash'] ?? false);

                        try {
                            return app(ExpenseFundingPaymentService::class)->update(
                                payment: $record,
                                amount: (float) ($data['amount'] ?? 0),
                                paymentDate: (string) ($data['payment_date'] ?? now()->toDateString()),
                                notes: $data['notes'] ?? null,
                                allowNegativeCash: $allowNegativeCash,
                            );
                        } catch (DomainException $exception) {
                            throw ValidationException::withMessages([
                                'amount' => $exception->getMessage(),
                            ]);
                        }
                    })
                    ->after(function (): void {
                        Notification::make()
                            ->title('Egreso actualizado correctamente')
                            ->success()
                            ->send();
                    }),
                Action::make('void')
                    ->label('Anular')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->visible(fn (ExpenseFundingPayment $record): bool => ! $record->is_void)
                    ->form([
                        Textarea::make('void_reason')
                            ->label('Motivo de anulación')
                            ->required()
                            ->rows(2)
                            ->maxLength(500),
                    ])
                    ->action(function (ExpenseFundingPayment $record, array $data): void {
                        try {
                            app(ExpenseFundingPaymentService::class)->void(
                                payment: $record,
                                reason: (string) ($data['void_reason'] ?? ''),
                            );

                            Notification::make()
                                ->title('Egreso anulado correctamente')
                                ->success()
                                ->send();
                        } catch (ValidationException $exception) {
                            throw $exception;
                        } catch (DomainException $exception) {
                            Notification::make()
                                ->title('No se pudo anular el egreso')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->defaultSort('payment_date', 'desc')
            ->heading('Egresos registrados para este gasto')
            ->description('Permite corregir montos y anular egresos para mantener trazabilidad de caja.')
            ->emptyStateHeading('Sin egresos registrados')
            ->emptyStateDescription('Registre el primer egreso para este gasto.')
            ->paginated([10, 25, 50]);
    }
}
