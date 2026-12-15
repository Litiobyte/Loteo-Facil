<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Owners\Services\ShareHoldingService;
use App\Models\CommunitySetting;
use App\Models\Lote;
use App\Support\ChileanNumber;
use Brick\Math\BigDecimal;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class AssignedAreaStatWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static ?int $sort = 16;

    protected int|string|array $columnSpan = ['md' => 3, '2xl' => 5];

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $settings = CommunitySetting::current();
        $shareArea = $settings->usesShares()
            ? app(ShareHoldingService::class)->totals()['equivalent_square_meters']
            : '0';
        $lotArea = $settings->usesLots()
            ? (string) Lote::query()
                ->where('estado', 'vendido')
                ->whereHas('propietarios', fn (Builder $owners) => $owners->where('lote_propietario.status', 'active'))
                ->sum('metros_cuadrados')
            : '0';

        return [
            Stat::make('Superficie equivalente (asignada)', ChileanNumber::formatHectares((string) BigDecimal::of($shareArea)->plus($lotArea)))
                ->description(match ($settings->mode) {
                    'shares' => 'Acciones vigentes',
                    'lots' => 'Lotes vendidos asignados',
                    default => 'Acciones y lotes vigentes',
                })
                ->icon('heroicon-o-squares-2x2')
                ->extraAttributes(['class' => 'lf-secondary-stat'])
                ->color('info'),
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
