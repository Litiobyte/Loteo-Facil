<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Collections\Enums\CollectionStatus;
use App\Filament\Admin\Resources\CollectionResource;
use App\Models\Collection;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PendingCollectionsWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static ?int $sort = 5;

    protected ?string $pollingInterval = '15s';

    protected function getStats(): array
    {
        $pending = Collection::query()
            ->pendingConfirmation()
            ->where('status', '!=', CollectionStatus::Cancelled->value);

        $count = (clone $pending)->count();
        $total = (clone $pending)->sum('amount');

        return [
            Stat::make('Pagos por confirmar', (string) $count)
                ->description($count > 0 ? 'Revise los comprobantes enviados por los socios' : 'Sin pagos pendientes')
                ->color($count > 0 ? 'warning' : 'success')
                ->url(CollectionResource::getUrl('index', [], true, 'admin')),
            Stat::make('Monto por confirmar', '$'.number_format((float) $total, 0, ',', '.'))
                ->description('No se incluye en saldos hasta confirmar')
                ->color($count > 0 ? 'warning' : 'success')
                ->url(CollectionResource::getUrl('index', [], true, 'admin')),
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'super_admin']) ?? false;
    }
}
