<x-filament-widgets::widget>
    @include('filament.admin.widgets.dashboard.styles')
    <div class="lf-dash-card lf-dash-alert-layout" wire:poll.30s>
        <div class="lf-dash-alerts" role="status">
            @if ($count > 0)
                <div class="lf-dash-alert lf-dash-warning">
                    <span>{{ $count }} recaudaciones pendientes de confirmación ({{ '$'.number_format((float) $total, 0, ',', '.') }})</span>
                    <x-filament::button size="sm" color="warning" tag="a" :href="\App\Filament\Admin\Resources\CollectionResource::getUrl('index', [], true, 'admin')">Revisar</x-filament::button>
                </div>
            @endif
            @if ($overdue > 0)
                <a class="lf-dash-alert lf-dash-danger" href="{{ \App\Filament\Admin\Resources\ExpenseResource::getUrl('index', [], true, 'admin') }}">Gastos vencidos por pagar: {{ '$'.number_format($overdue, 0, ',', '.') }}</a>
            @endif
            @if ($unapplied > 0)
                <div class="lf-dash-alert lf-dash-info">Dinero sin aplicar: {{ '$'.number_format($unapplied, 0, ',', '.') }}</div>
            @endif
            @if ($count === 0 && $overdue <= 0 && $unapplied <= 0)
                <span class="lf-dash-green">✓ Sin alertas pendientes</span>
            @endif
        </div>
        <div class="lf-dash-actions">
            @if (\App\Filament\Admin\Resources\CollectionResource::canCreate())
                <x-filament::button tag="a" size="sm" :href="\App\Filament\Admin\Resources\CollectionResource::getUrl('create', [], true, 'admin')">+ Recaudación</x-filament::button>
            @endif
            @if (\App\Filament\Admin\Resources\ExpenseResource::canCreate())
                <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Admin\Resources\ExpenseResource::getUrl('create', [], true, 'admin')">+ Gasto</x-filament::button>
            @endif
            @if (\App\Filament\Admin\Resources\PartnerChargeResource::canAccess())
                <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Admin\Resources\PartnerChargeResource::getUrl('index', [], true, 'admin')">Consultar cobros</x-filament::button>
            @endif
            @if (\App\Filament\Admin\Resources\ExpenseFundingPayments\ExpenseFundingPaymentResource::canAccess())
                <x-filament::button tag="a" size="sm" color="gray" :href="\App\Filament\Admin\Resources\ExpenseFundingPayments\ExpenseFundingPaymentResource::getUrl('index', [], true, 'admin')">+ Egreso</x-filament::button>
            @endif
        </div>
    </div>
</x-filament-widgets::widget>
