<?php

namespace App\Filament\Admin\Widgets;

use App\Domain\Charges\Enums\ChargeStatus;
use App\Filament\Admin\Resources\PartnerChargeResource;
use App\Models\PartnerCharge;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\DB;

class TopDelinquentOwnersWidget extends TableWidget
{
    protected static ?int $sort = 21;

    protected int|string|array $columnSpan = [
        'md' => 4,
        '2xl' => 7,
    ];

    public function table(Table $table): Table
    {
        return $table
            ->heading('Top morosos')
            ->records(fn (): array => $this->getRows())
            ->columns([
                TextColumn::make('propietario_nombre')
                    ->label('Propietario')
                    ->limit(24, '…')
                    ->tooltip(fn (array $record): ?string => mb_strlen($record['propietario_nombre']) > 24 ? $record['propietario_nombre'] : null),
                TextColumn::make('overdue_total')->label('Saldo vencido')->money('CLP', locale: 'es_CL')->alignEnd(),
            ])
            ->headerActions([
                Action::make('viewCharges')
                    ->label('Revisar todos los cobros')
                    ->url(fn (): string => PartnerChargeResource::getUrl('index', [], true, 'admin'))
                    ->color('warning'),
            ])
            ->emptyStateHeading('No hay propietarios con deuda vencida actualmente.')
            ->filters([])
            ->searchable(false)
            ->paginated(false)
            ->poll('60s');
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
            ->limit(10)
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
