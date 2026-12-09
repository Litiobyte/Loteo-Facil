<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Collections\Enums\CollectionStatus;
use App\Models\Collection;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CollectionsOverview extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '15s';

    protected function getStats(): array
    {
        $totals = Collection::query()
            ->confirmed()
            ->where('status', '!=', CollectionStatus::Cancelled->value)
            ->selectRaw('COALESCE(SUM(amount), 0) AS total_amount')
            ->selectRaw('COALESCE(SUM(applied_amount), 0) AS applied_amount')
            ->selectRaw('COALESCE(SUM(unapplied_amount), 0) AS unapplied_amount')
            ->selectRaw('COUNT(CASE WHEN unapplied_amount > 0 THEN 1 END) AS with_balance')
            ->firstOrFail();

        return [
            Stat::make('Total recaudado', $this->money($totals->total_amount))
                ->description('Recaudaciones no canceladas')
                ->color('primary'),
            Stat::make('Total aplicado', $this->money($totals->applied_amount))
                ->description('Importe imputado a cobros')
                ->color('success'),
            Stat::make('Dinero sin aplicar', $this->money($totals->unapplied_amount))
                ->description('Disponible para aplicar')
                ->color((float) $totals->unapplied_amount > 0 ? 'warning' : 'success'),
            Stat::make('Recaudaciones con saldo', (string) $totals->with_balance)
                ->description('Pagos con importe no aplicado')
                ->color((int) $totals->with_balance > 0 ? 'warning' : 'success'),
        ];
    }

    private function money(mixed $amount): string
    {
        return '$'.number_format((float) $amount, 2, ',', '.');
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'super_admin']) ?? false;
    }
}
