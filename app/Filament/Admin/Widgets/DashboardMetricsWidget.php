<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Balances\Services\CashBalanceService;
use App\Domain\Charges\Enums\ChargeStatus;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\PartnerCharge;
use Filament\Widgets\Widget;

class DashboardMetricsWidget extends Widget
{
    protected string $view = 'filament.admin.widgets.dashboard.metrics';

    protected static ?int $sort = 10;

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $cash = app(CashBalanceService::class)->getAvailableCash();
        $pending = (float) PartnerCharge::query()
            ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
            ->sum('remaining_amount');
        $overdue = (float) Expense::query()
            ->where('status', ExpenseStatus::Distributed->value)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', now()->toDateString())
            ->selectRaw('COALESCE(SUM(CASE WHEN amount - funded_amount > 0 THEN amount - funded_amount ELSE 0 END), 0) as overdue_balance')
            ->value('overdue_balance');

        return [
            'cash' => $cash,
            'pending' => $pending,
            'overdue' => $overdue,
            'coverage' => $overdue > 0 ? (float) $cash / $overdue * 100 : 0,
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
