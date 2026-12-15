<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Owners\Services\ShareContributionService;
use App\Domain\Owners\Services\ShareHoldingService;
use App\Models\Propietario;
use App\Models\ShareContribution;
use App\Models\ShareHolding;
use App\Support\ChileanNumber;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Locked;

class ShareContributionsStatWidget extends StatsOverviewWidget
{
    #[Locked]
    public ?int $ownerId = null;

    protected function getStats(): array
    {
        abort_unless(static::canView(), 403);
        if ($this->ownerId !== null) {
            $owner = Propietario::query()->with(['shareHoldings', 'shareContributions'])->findOrFail($this->ownerId);
            $totals = $owner->shareTotals();
            $summary = app(ShareContributionService::class)->summary($owner);

            return [
                Stat::make('Acciones vigentes', ShareHolding::displayQuantity($totals['quantity'])),
                Stat::make('Superficie equivalente', ChileanNumber::formatHectares($totals['square_meters']))->description('No implica asignación de un lote'),
                Stat::make('Total aportado', $owner->shareContributions->isEmpty() ? 'No informado' : '$'.ChileanNumber::format($summary['recorded_amount']))
                    ->description($summary['has_unknown_history'] ? 'Historial desconocido / parcial' : 'Importes registrados'),
                Stat::make('Última adquisición', $owner->shareHoldings()->whereHas('movements', fn ($query) => $query->whereIn('type', ['acquire', 'historical_opening']))->max('acquired_at') ?? 'Desconocida'),
            ];
        }
        $totals = app(ShareHoldingService::class)->totals();
        $contributionsTotal = ShareContribution::query()->sum('amount');
        $ownersWithoutInformation = count(app(ShareContributionService::class)->ownerIdsWithUnknownHistory());

        return [
            Stat::make('Acciones vigentes', ShareHolding::displayQuantity($totals['active'])),
            Stat::make('Superficie equivalente', ChileanNumber::formatHectares($totals['equivalent_square_meters'])),
            Stat::make('Aportes registrados', '$'.ChileanNumber::format($contributionsTotal))->description('Importes conocidos, no saldo de caja'),
            Stat::make('Socios con acciones', Propietario::query()->whereHas('shareHoldings', fn ($query) => $query->where('status', 'active')->where('quantity', '>', 0))->count())
                ->description("Socios sin información: {$ownersWithoutInformation}")->color($ownersWithoutInformation > 0 ? 'warning' : 'success'),
        ];
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'super_admin']) ?? false;
    }
}
