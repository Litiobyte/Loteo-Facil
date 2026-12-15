<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Widgets\Concerns\InteractsWithOwnerDelinquencyMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DelinquentOwnersStatWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    use InteractsWithOwnerDelinquencyMetrics;

    protected static ?int $sort = 13;

    protected int|string|array $columnSpan = ['md' => 3, '2xl' => 5];

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $metrics = $this->getOwnerDelinquencyMetrics();

        return [
            Stat::make('Socios morosos', number_format($metrics['delinquent_owners_count'], 0, ',', '.'))
                ->description('Con cobros pendientes o parciales')
                ->icon('heroicon-o-user-minus')
                ->extraAttributes(['class' => 'lf-secondary-stat'])
                ->color($metrics['delinquent_owners_count'] > 0 ? 'danger' : 'success'),
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
