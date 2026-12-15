<?php

namespace App\Filament\Admin\Widgets\Concerns;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Models\CommunitySetting;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use Illuminate\Database\Eloquent\Builder;

trait InteractsWithOwnerDelinquencyMetrics
{
    /**
     * Counts owners with overdue and upcoming charges independently; an owner may be in both groups.
     *
     * @return array{active_owners_count: int, delinquent_owners_count: int, owners_on_time_count: int, morosos: int, pendientes_no_vencidos: int}
     */
    protected function getOwnerDelinquencyDetailedMetrics(): array
    {
        $settings = CommunitySetting::current();
        $activeOwnerIds = Propietario::query()
            ->where(function (Builder $query) use ($settings): void {
                if ($settings->usesLots()) {
                    $query->whereHas('lotes', fn (Builder $lots) => $lots
                        ->where('lote_propietario.status', 'active')
                        ->where('lotes.estado', 'vendido'));
                }

                if ($settings->usesShares()) {
                    $query->orWhereHas('shareHoldings', fn (Builder $holdings) => $holdings
                        ->where('status', 'active')
                        ->where('quantity', '>', 0));
                }
            })
            ->pluck('id');
        $charges = PartnerCharge::query()
            ->whereIn('propietario_id', $activeOwnerIds)
            ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value]);
        $activeOwnersCount = $activeOwnerIds->count();
        $ownersWithBalanceCount = (clone $charges)->distinct('propietario_id')->count('propietario_id');

        return [
            'active_owners_count' => $activeOwnersCount,
            'delinquent_owners_count' => $ownersWithBalanceCount,
            'owners_on_time_count' => max(0, $activeOwnersCount - $ownersWithBalanceCount),
            'morosos' => (clone $charges)->whereDate('due_date', '<', now()->toDateString())->distinct('propietario_id')->count('propietario_id'),
            'pendientes_no_vencidos' => (clone $charges)->whereDate('due_date', '>=', now()->toDateString())->distinct('propietario_id')->count('propietario_id'),
        ];
    }

    /**
     * @return array{active_owners_count: int, delinquent_owners_count: int, owners_on_time_count: int}
     */
    protected function getOwnerDelinquencyMetrics(): array
    {
        $settings = CommunitySetting::current();
        $activeOwnerIds = Propietario::query()
            ->where(function (Builder $query) use ($settings): void {
                if ($settings->usesLots()) {
                    $query->whereHas('lotes', fn (Builder $lots) => $lots
                        ->where('lote_propietario.status', 'active')
                        ->where('lotes.estado', 'vendido'));
                }

                if ($settings->usesShares()) {
                    $query->orWhereHas('shareHoldings', fn (Builder $holdings) => $holdings
                        ->where('status', 'active')
                        ->where('quantity', '>', 0));
                }
            })
            ->pluck('id');

        $activeOwnersCount = $activeOwnerIds->count();

        $delinquentOwnersCount = $activeOwnersCount > 0
            ? (int) PartnerCharge::query()
                ->whereIn('propietario_id', $activeOwnerIds)
                ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
                ->distinct('propietario_id')
                ->count('propietario_id')
            : 0;

        return [
            'active_owners_count' => $activeOwnersCount,
            'delinquent_owners_count' => $delinquentOwnersCount,
            'owners_on_time_count' => max(0, $activeOwnersCount - $delinquentOwnersCount),
        ];
    }
}
