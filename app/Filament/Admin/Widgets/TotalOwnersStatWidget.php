<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Widgets\Concerns\InteractsWithOwnerDelinquencyMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TotalOwnersStatWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    use InteractsWithOwnerDelinquencyMetrics;

    protected static ?int $sort = 15;

    protected int|string|array $columnSpan = ['md' => 3, '2xl' => 5];

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $metrics = $this->getOwnerDelinquencyMetrics();

        return [
            Stat::make('Total de socios', number_format($metrics['active_owners_count'], 0, ',', '.'))
                ->description('Con participación vigente')
                ->icon('heroicon-o-users')
                ->extraAttributes(['class' => 'lf-secondary-stat'])
                ->color('info'),
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
