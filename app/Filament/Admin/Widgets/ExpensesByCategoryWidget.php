<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Models\Expense;
use Filament\Widgets\Widget;
use Livewire\Attributes\On;

class ExpensesByCategoryWidget extends Widget
{
    protected static ?bool $isLazyLoaded = false;

    protected string $view = 'filament.admin.widgets.dashboard.expenses-by-category';

    protected static ?int $sort = 30;

    protected int|string|array $columnSpan = ['default' => 'full', 'md' => 7, 'xl' => 7, '2xl' => 12];

    public string $period = '6';

    #[On('dashboard-period-changed')]
    public function syncPeriod(string $period): void
    {
        $this->period = in_array($period, ['3', '6', '12', '24'], true) ? $period : '6';
    }

    /**
     * Livewire re-renders after this action; getViewData queries fresh totals without caching.
     */
    public function refreshData(): void {}

    protected function getViewData(): array
    {
        $months = in_array($this->period, ['3', '6', '12', '24'], true) ? (int) $this->period : 6;
        $rows = Expense::query()
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->where('expenses.status', '!=', ExpenseStatus::Cancelled->value)
            ->whereBetween('expenses.expense_date', [now()->subMonths($months - 1)->startOfMonth(), now()->endOfMonth()])
            ->groupBy('expense_categories.id', 'expense_categories.name')
            ->selectRaw('expense_categories.name as name, SUM(expenses.amount) as total')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => ['name' => $row->name, 'total' => (float) $row->total])
            ->all();

        if (count($rows) > 8) {
            $other = array_sum(array_column(array_slice($rows, 7), 'total'));
            $rows = [...array_slice($rows, 0, 7), ['name' => 'Otras', 'total' => $other]];
        }

        $total = array_sum(array_column($rows, 'total'));
        $colors = ['#1e6432', '#936000', '#0b2e57', '#5f8d6b', '#c2a36b', '#7f9fb8', '#a4b494', '#8d8d8d'];
        $offset = 0;
        foreach ($rows as $index => &$row) {
            $row['percent'] = $total > 0 ? $row['total'] / $total * 100 : 0;
            $row['offset'] = $offset;
            $row['color'] = $colors[$index % count($colors)];
            $offset += $row['percent'];
        }
        unset($row);

        return compact('rows', 'total', 'months');
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
