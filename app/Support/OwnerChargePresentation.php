<?php

namespace App\Support;

use App\Domain\Expenses\Enums\ExpenseDistributionType;
use App\Models\PartnerCharge;
use Illuminate\Support\Collection;

class OwnerChargePresentation
{
    /**
     * Read only the participation recorded at issue; never reconstruct it from current holdings.
     *
     * @return array{method: string, explanation: string, base: ?string, total: ?string, baseLabel: string, totalLabel: string}
     */
    public static function participation(PartnerCharge $charge): array
    {
        $type = $charge->calculation_type;
        $snapshot = $charge->distribution_snapshot ?? [];
        [$baseLabel, $totalLabel, $explanation] = match ($type) {
            ExpenseDistributionType::ProportionalByShares => ['Mis acciones al emitir', 'Total de acciones consideradas', 'El gasto se reparte según las acciones registradas al emitir el cobro.'],
            ExpenseDistributionType::ProportionalByEquivalentArea => ['Mi superficie equivalente al emitir', 'Superficie equivalente considerada', 'El gasto se reparte según la superficie equivalente registrada al emitir el cobro.'],
            ExpenseDistributionType::ProportionalByHectares => ['Mis hectáreas al emitir', 'Total de hectáreas consideradas', 'El gasto se reparte según las hectáreas registradas al emitir el cobro.'],
            ExpenseDistributionType::EqualByPartner => ['Mi participación', 'Propietarios considerados', 'El gasto se reparte en partes iguales entre los propietarios incluidos.'],
            ExpenseDistributionType::Manual => ['', '', 'El monto fue asignado de forma personalizada por la administración.'],
        };
        $base = $snapshot['base'] ?? ($type === ExpenseDistributionType::ProportionalByHectares ? $charge->partner_hectares_at_moment : null);
        $total = $snapshot['total_base'] ?? ($type === ExpenseDistributionType::ProportionalByHectares ? $charge->total_hectares_at_moment : null);
        $format = fn (mixed $value): ?string => $type === ExpenseDistributionType::ProportionalByEquivalentArea
            ? ChileanNumber::formatHectares($value)
            : ChileanNumber::format($value);

        return [
            'method' => $type->getLabel(),
            'explanation' => $explanation,
            'base' => $type === ExpenseDistributionType::Manual ? null : $format($base),
            'total' => $type === ExpenseDistributionType::Manual ? null : $format($total),
            'baseLabel' => $baseLabel,
            'totalLabel' => $totalLabel,
        ];
    }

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
