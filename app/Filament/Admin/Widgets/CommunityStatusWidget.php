<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Owners\Services\ShareHoldingService;
use App\Filament\Admin\Widgets\Concerns\InteractsWithOwnerDelinquencyMetrics;
use App\Models\CommunitySetting;
use App\Models\Lote;
use App\Support\ChileanNumber;
use Brick\Math\BigDecimal;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

class CommunityStatusWidget extends Widget
{
    use InteractsWithOwnerDelinquencyMetrics;

    protected string $view = 'filament.admin.widgets.dashboard.community-status';

    protected static ?int $sort = 12;

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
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
        $metrics = $this->getOwnerDelinquencyDetailedMetrics();

        return [
            ...$metrics,
            'area' => ChileanNumber::formatHectares((string) BigDecimal::of($shareArea)->plus($lotArea)),
            'areaDescription' => match ($settings->mode) {
                'shares' => 'Acciones vigentes',
                'lots' => 'Lotes vendidos asignados',
                default => 'Acciones y lotes vigentes',
            },
            'compliance' => $metrics['active_owners_count'] > 0
                ? $metrics['owners_on_time_count'] / $metrics['active_owners_count'] * 100
                : 0,
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
