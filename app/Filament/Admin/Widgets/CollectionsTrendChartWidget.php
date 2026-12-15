<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Models\CollectionAllocation;
use App\Models\Expense;
use App\Models\ExpenseFundingPayment;
use App\Models\PartnerCharge;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CollectionsTrendChartWidget extends ChartWidget
{
    protected static ?int $sort = 20;

    protected string $view = 'filament.admin.widgets.financial-trend-chart';

    public string $activeTab = 'collections';

    public string $period = '6';

    /**
     * @return array<string, string>
     */
    public function getPeriodOptions(): array
    {
        return [
            '3' => '3 meses',
            '6' => '6 meses',
            '12' => '1 año',
            '36' => '3 años',
        ];
    }

    public function getHeading(): string
    {
        $phrase = [
            '3' => 'últimos 3 meses',
            '6' => 'últimos 6 meses',
            '12' => 'último año',
            '36' => 'últimos 3 años',
        ][$this->period] ?? 'últimos 6 meses';

        return "Tendencias financieras ({$phrase})";
    }

    public function selectPeriod(): void
    {
        if (! array_key_exists($this->period, $this->getPeriodOptions())) {
            $this->period = '6';
        }

        $this->cachedData = null;
        $this->updateChartData();
    }

    protected int|string|array $columnSpan = [
        'md' => 8,
        'xl' => 8,
        '2xl' => 13,
    ];

    protected ?string $pollingInterval = '60s';

    protected function getData(): array
    {
        if ($this->activeTab === 'cumulative') {
            return $this->getExpensesCumulativeData();
        }

        if ($this->activeTab === 'expenses') {
            return $this->getExpensesData();
        }

        $months = $this->getMonths((int) $this->period);

        $emittedByMonth = PartnerCharge::query()
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [
                $months[0]['start']->copy()->startOfDay(),
                $months[count($months) - 1]['end']->copy()->endOfDay(),
            ])
            ->selectRaw($this->monthKeyExpression('due_date').' as month_key')
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount')
            ->groupBy('month_key')
            ->pluck('total_amount', 'month_key');

        $recoveredByMonth = CollectionAllocation::query()
            ->join('collections', 'collections.id', '=', 'collection_allocations.collection_id')
            ->whereBetween('collections.collection_date', [
                $months[0]['start']->copy()->startOfDay(),
                $months[count($months) - 1]['end']->copy()->endOfDay(),
            ])
            ->selectRaw($this->monthKeyExpression('collections.collection_date').' as month_key')
            ->selectRaw('COALESCE(SUM(collection_allocations.amount), 0) as total_amount')
            ->groupBy('month_key')
            ->pluck('total_amount', 'month_key');

        $labels = [];
        $emittedSeries = [];
        $recoveredSeries = [];

        foreach ($months as $month) {
            $monthKey = $month['key'];
            $labels[] = $month['label'];
            $emittedSeries[] = round((float) ($emittedByMonth[$monthKey] ?? 0), 2);
            $recoveredSeries[] = round((float) ($recoveredByMonth[$monthKey] ?? 0), 2);
        }

        return [
            'datasets' => [
                [
                    'label' => 'Cobros emitidos',
                    'data' => $emittedSeries,
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.15)',
                    'tension' => 0.3,
                ],
                [
                    'label' => 'Cobros recuperados',
                    'data' => $recoveredSeries,
                    'borderColor' => '#16a34a',
                    'backgroundColor' => 'rgba(22, 163, 74, 0.15)',
                    'tension' => 0.3,
                ],
            ],
            'labels' => $labels,
        ];
    }

    public function selectTab(string $tab): void
    {
        if (! in_array($tab, ['collections', 'expenses', 'cumulative'], true) || $tab === $this->activeTab) {
            return;
        }

        $this->activeTab = $tab;
        $this->cachedData = null;
        $this->updateChartData();
    }

    private function getExpensesData(): array
    {
        $months = $this->getMonths((int) $this->period);
        $start = $months[0]['start']->copy()->startOfDay();
        $end = $months[count($months) - 1]['end']->copy()->endOfDay();

        $expensesByMonth = $this->getExpensesByMonth($start, $end);

        $paymentsByMonth = ExpenseFundingPayment::query()
            ->where('is_void', false)
            ->whereBetween('payment_date', [$start, $end])
            ->selectRaw($this->monthKeyExpression('payment_date').' as month_key')
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount')
            ->groupBy('month_key')
            ->pluck('total_amount', 'month_key');

        return [
            'datasets' => [
                [
                    'label' => 'Gastos registrados',
                    'data' => array_map(fn (array $month): float => round((float) ($expensesByMonth[$month['key']] ?? 0), 2), $months),
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => 'rgba(245, 158, 11, 0.15)',
                    'tension' => 0.3,
                ],
                [
                    'label' => 'Egresos (pagos de gastos)',
                    'data' => array_map(fn (array $month): float => round((float) ($paymentsByMonth[$month['key']] ?? 0), 2), $months),
                    'borderColor' => '#16a34a',
                    'backgroundColor' => 'rgba(22, 163, 74, 0.15)',
                    'tension' => 0.3,
                ],
            ],
            'labels' => array_column($months, 'label'),
        ];
    }

    private function getExpensesCumulativeData(): array
    {
        $months = $this->getMonths((int) $this->period);
        $start = $months[0]['start']->copy()->startOfDay();
        $end = $months[count($months) - 1]['end']->copy()->endOfDay();

        $expensesByMonth = $this->getExpensesByMonth($start, $end);

        $cumulative = [];
        $runningTotal = 0.0;

        foreach ($months as $month) {
            $runningTotal += (float) ($expensesByMonth[$month['key']] ?? 0);
            $cumulative[] = round($runningTotal, 2);
        }

        return [
            'datasets' => [
                [
                    'label' => 'Gastos acumulados',
                    'data' => $cumulative,
                    'borderColor' => '#6366f1',
                    'backgroundColor' => 'rgba(99, 102, 241, 0.15)',
                    'tension' => 0.3,
                ],
            ],
            'labels' => array_column($months, 'label'),
        ];
    }

    /**
     * @return Collection<string, float|int|string>
     */
    private function getExpensesByMonth(Carbon $start, Carbon $end)
    {
        return Expense::query()
            ->where('status', '!=', ExpenseStatus::Cancelled->value)
            ->whereBetween('expense_date', [$start, $end])
            ->selectRaw($this->monthKeyExpression('expense_date').' as month_key')
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount')
            ->groupBy('month_key')
            ->pluck('total_amount', 'month_key');
    }

    protected function getType(): string
    {
        return 'line';
    }

    private function monthKeyExpression(string $column): string
    {
        return DB::connection()->getDriverName() === 'mysql'
            ? "DATE_FORMAT({$column}, '%Y-%m')"
            : "strftime('%Y-%m', {$column})";
    }

    /**
     * @return array<int, array{key: string, label: string, start: Carbon, end: Carbon}>
     */
    private function getMonths(int $monthsCount): array
    {
        $monthsCount = max(1, min($monthsCount, 36));
        $start = now()->subMonths($monthsCount - 1)->startOfMonth();
        $months = [];

        for ($i = 0; $i < $monthsCount; $i++) {
            $current = $start->copy()->addMonths($i);

            $months[] = [
                'key' => $current->format('Y-m'),
                'label' => $current->translatedFormat('M y'),
                'start' => $current->copy()->startOfMonth(),
                'end' => $current->copy()->endOfMonth(),
            ];
        }

        return $months;
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
