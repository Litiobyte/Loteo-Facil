<?php

namespace App\Domain\Statements\Services;

use App\Models\PartnerCharge;
use App\Models\Propietario;
use Illuminate\Support\Collection;

class AdminOwnerStatementService
{
    public function __construct(private readonly PartnerStatementService $statements) {}

    /**
     * Share contributions live in a separate ledger and are never included here.
     *
     * @return array{summary: array, overdue: float, upcoming: float, undated: float, movements: Collection, recent: Collection}
     */
    public function generate(Propietario $owner): array
    {
        $statement = $this->statements->generateStatement($owner);
        $pending = $statement['charges']->filter(
            fn (PartnerCharge $charge): bool => in_array($charge->status->value, ['pending', 'partial'], true)
        );
        $today = today();
        $movements = $statement['timeline']->reject(
            fn (array $movement): bool => $movement['status'] === 'cancelled'
        )->values();

        return [
            'summary' => $statement['summary'],
            'overdue' => round((float) $pending->filter(fn (PartnerCharge $charge): bool => $charge->due_date !== null && $charge->due_date->lt($today))->sum('remaining_amount'), 2),
            'upcoming' => round((float) $pending->filter(fn (PartnerCharge $charge): bool => $charge->due_date !== null && $charge->due_date->gte($today))->sum('remaining_amount'), 2),
            'undated' => round((float) $pending->whereNull('due_date')->sum('remaining_amount'), 2),
            'movements' => $movements,
            'recent' => $movements->whereIn('type', ['charge', 'payment'])->take(3)->values(),
        ];
    }
}
