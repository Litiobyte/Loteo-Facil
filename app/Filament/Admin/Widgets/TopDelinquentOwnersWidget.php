<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Models\PartnerCharge;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;

class TopDelinquentOwnersWidget extends Widget
{
    protected string $view = 'filament.admin.widgets.dashboard.top-overdue-owners';

    protected static ?int $sort = 21;

    protected int|string|array $columnSpan = [
        'default' => 'full',
        'md' => 5,
        'xl' => 5,
        '2xl' => 8,
    ];

    protected function getViewData(): array
    {
        $rows = $this->getRows();

        return ['rows' => $rows, 'max' => $rows === [] ? 0 : max(array_column($rows, 'overdue_total'))];
    }

    private function getRows(): array
    {
        $nameExpression = DB::connection()->getDriverName() === 'mysql'
            ? "MAX(TRIM(CONCAT(propietarios.nombre, ' ', propietarios.apellido)))"
            : "MAX(TRIM(propietarios.nombre || ' ' || propietarios.apellido))";

        $rows = PartnerCharge::query()
            ->whereDate('partner_charges.due_date', '<', now()->toDateString())
            ->whereIn('partner_charges.status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
            ->join('propietarios', 'propietarios.id', '=', 'partner_charges.propietario_id')
            ->groupBy('partner_charges.propietario_id', 'propietarios.nombre', 'propietarios.apellido')
            ->selectRaw('partner_charges.propietario_id as propietario_id')
            ->selectRaw("{$nameExpression} as propietario_nombre")
            ->selectRaw('COUNT(partner_charges.id) as overdue_count')
            ->selectRaw('COALESCE(SUM(partner_charges.remaining_amount), 0) as overdue_total')
            ->orderByDesc('overdue_total')
            ->limit(5)
            ->get()
            ->map(function ($row): array {
                return [
                    'id' => (int) $row->propietario_id,
                    'propietario_id' => (int) $row->propietario_id,
                    'propietario_nombre' => (string) $row->propietario_nombre,
                    'overdue_count' => (int) $row->overdue_count,
                    'overdue_total' => round((float) $row->overdue_total, 2),
                ];
            })
            ->all();

        return $rows;
    }

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'admin']) ?? false;
    }
}
