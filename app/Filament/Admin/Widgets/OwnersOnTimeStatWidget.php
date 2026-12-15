<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Widgets\Concerns\InteractsWithOwnerDelinquencyMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OwnersOnTimeStatWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    use InteractsWithOwnerDelinquencyMetrics;

    protected static ?int $sort = 14;

    protected int|string|array $columnSpan = ['md' => 3, '2xl' => 5];

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $metrics = $this->getOwnerDelinquencyMetrics();

        return [
            Stat::make('Socios al día', number_format($metrics['owners_on_time_count'], 0, ',', '.'))
                ->description('Sin cobros pendientes')
                ->icon('heroicon-o-check-circle')
                ->extraAttributes(['class' => 'lf-secondary-stat'])
                ->color('success'),
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
