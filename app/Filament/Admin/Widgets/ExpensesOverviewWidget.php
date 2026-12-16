<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Models\Expense;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

class ExpensesOverviewWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected string $view = 'filament.admin.widgets.expenses-overview';

    protected int|string|array $columnSpan = 'full';

    public string $period = 'current_month';

    /**
     * Períodos disponibles con su etiqueta traducida.
     *
     * @return array<string, string>
     */
    public function getPeriodOptions(): array
    {
        return [
            'current_month' => now()->translatedFormat('F Y'),
            'previous_month' => now()->subMonthNoOverflow()->translatedFormat('F Y'),
            'current_year' => 'Año '.now()->translatedFormat('Y'),
            'all' => 'Todo el historial',
        ];
    }

    /**
     * Rango del período seleccionado. El límite superior nunca excede hoy:
     * los gastos futuros no son obligaciones del período.
     *
     * @return array{from: ?string, to: string}
     */
    public function periodBounds(): array
    {
        $today = today()->toDateString();

        return match ($this->period) {
            'previous_month' => [
                'from' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                'to' => now()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            'current_year' => ['from' => now()->startOfYear()->toDateString(), 'to' => $today],
            'all' => ['from' => null, 'to' => $today],
            default => ['from' => now()->startOfMonth()->toDateString(), 'to' => $today],
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $bounds = $this->periodBounds();
        $paidCondition = 'amount - funded_amount > 0.004';

        $summary = Expense::query()
            ->where('status', '!=', ExpenseStatus::Cancelled->value)
            ->whereDate('expense_date', '<=', $bounds['to'])
            ->when(
                $bounds['from'],
                fn (Builder $query, string $from): Builder => $query->whereDate('expense_date', '>=', $from),
            )
            ->selectRaw(implode(', ', [
                'COUNT(*) as expenses_count',
                'COALESCE(SUM(amount), 0) as total',
                'COALESCE(SUM(funded_amount), 0) as paid',
                'COALESCE(SUM(CASE WHEN status = ? THEN amount ELSE 0 END), 0) as undistributed',
                "COALESCE(SUM(CASE WHEN {$paidCondition} THEN amount - funded_amount ELSE 0 END), 0) as pending_payment",
                "COALESCE(SUM(CASE WHEN {$paidCondition} THEN 1 ELSE 0 END), 0) as pending_payment_count",
                'COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) as undistributed_count',
            ]), [ExpenseStatus::Registered->value, ExpenseStatus::Registered->value])
            ->first();

        $total = (float) $summary?->total;
        $paid = (float) $summary?->paid;

        return [
            'periodOptions' => $this->getPeriodOptions(),
            'periodLabel' => $this->getPeriodOptions()[$this->period] ?? $this->period,
            'stats' => [
                [
                    'key' => 'total',
                    'label' => 'Gastos del período',
                    'amount' => $this->formatMoney($total),
                    'note' => sprintf('%d gastos registrados', (int) $summary?->expenses_count),
                    'tone' => 'green',
                ],
                [
                    'key' => 'paid',
                    'label' => 'Total pagado',
                    'amount' => $this->formatMoney($paid),
                    'note' => sprintf('%d%% del monto del período', $total > 0 ? (int) round($paid / $total * 100) : 0),
                    'tone' => 'green',
                ],
                [
                    'key' => 'pending_payment',
                    'label' => 'Pendiente de pago',
                    'amount' => $this->formatMoney(max(0, $total - $paid)),
                    'note' => sprintf('%d gastos con saldo', (int) $summary?->pending_payment_count),
                    'tone' => 'amber',
                ],
                [
                    'key' => 'undistributed',
                    'label' => 'Pendiente de distribuir',
                    'amount' => $this->formatMoney((float) $summary?->undistributed),
                    'note' => sprintf('%d gastos sin distribuir', (int) $summary?->undistributed_count),
                    'tone' => 'amber',
                ],
            ],
        ];
    }

    private function formatMoney(float $value): string
    {
        return '$'.number_format($value, 0, ',', '.');
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
