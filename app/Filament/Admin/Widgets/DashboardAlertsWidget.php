<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Collections\Enums\CollectionStatus;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Models\Collection;
use App\Models\Expense;
use Filament\Widgets\Widget;

class DashboardAlertsWidget extends Widget
{
    protected string $view = 'filament.admin.widgets.dashboard.alerts';

    protected static ?int $sort = 11;

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $pending = Collection::query()
            ->pendingConfirmation()
            ->where('status', '!=', CollectionStatus::Cancelled->value);
        $count = (clone $pending)->count();
        $total = (clone $pending)->sum('amount');
        $overdue = (float) Expense::query()
            ->where('status', ExpenseStatus::Distributed->value)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', now()->toDateString())
            ->selectRaw('COALESCE(SUM(CASE WHEN amount - funded_amount > 0 THEN amount - funded_amount ELSE 0 END), 0) as overdue_balance')
            ->value('overdue_balance');
        $unapplied = (float) Collection::query()
            ->confirmed()
            ->where('status', '!=', CollectionStatus::Cancelled->value)
            ->selectRaw('COALESCE(SUM(unapplied_amount), 0) as unapplied_amount')
            ->value('unapplied_amount');

        return compact('count', 'total', 'overdue', 'unapplied');
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
