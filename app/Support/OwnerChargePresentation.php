<?php

namespace App\Support;

use App\Models\PartnerCharge;
use Illuminate\Support\Collection;

class OwnerChargePresentation
{
    public static function concept(PartnerCharge $charge): string
    {
        if ($charge->charge_type === 'balance_consolidation' || ! filled($charge->expense?->title)) {
            return filled($charge->description) ? $charge->description : "Cobro #{$charge->id}";
        }

        $month = $charge->expense->expense_date?->format('Y-m');

        return "Cobro por {$charge->expense->title}".($month ? " - {$month}" : '');
    }

    public static function category(PartnerCharge $charge): ?string
    {
        if ($charge->charge_type === 'balance_consolidation' || ! $charge->expense) {
            return null;
        }

        return $charge->expense->category?->name ?: 'Sin categoría';
    }

    /**
     * Project already-loaded statement data without changing the shared timeline.
     *
     * @param  Collection<int, array<string, mixed>>  $timeline
     * @param  Collection<int, PartnerCharge>  $charges
     * @return Collection<int, array<string, mixed>>
     */
    public static function timeline(Collection $timeline, Collection $charges): Collection
    {
        $chargesById = $charges->keyBy('id');

        return $timeline->map(function (array $movement) use ($chargesById): array {
            if ($movement['type'] === 'charge' && ($charge = $chargesById->get($movement['related_id']))) {
                $movement['description'] = self::concept($charge);
                $movement['category'] = self::category($charge);
            }

            return $movement;
        });
    }
}
