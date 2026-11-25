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
