<?php

namespace App\Filament\Owner\Resources\Cobros\Pages;

use App\Filament\Owner\Resources\Cobros\MisCobrosResource;
use App\Support\OwnerChargePresentation;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ViewCobro extends ViewRecord
{
    protected static string $resource = MisCobrosResource::class;

    protected string $view = 'filament.owner.pages.cobro-detalle';

    public function getHeading(): string
    {
        return '';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getViewData(): array
    {
        $charge = $this->getRecord();
        $charge->loadMissing([
            'expense.category',
            'sourceLinks.consolidatedCharge',
            'consolidationLinks',
            'allocations' => fn (HasMany $query): HasMany => $query
                ->whereHas('payment', fn (Builder $payments): Builder => $payments->confirmed()->where('status', '!=', 'cancelled'))
                ->with('payment')->orderBy('allocated_at'),
        ]);

        return [
            'charge' => $charge,
            'participation' => OwnerChargePresentation::participation($charge),
            'sourceCharges' => $charge->charge_type === 'balance_consolidation'
                ? MisCobrosResource::getEloquentQuery()->whereKey($charge->consolidationLinks->pluck('source_charge_id'))->get()->keyBy('id')
                : collect(),
        ];
    }
}
