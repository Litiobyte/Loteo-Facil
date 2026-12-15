<x-filament-widgets::widget>
    @include('filament.admin.widgets.dashboard.styles')
    <div class="lf-dash-metrics" wire:poll.30s>
        <div class="lf-dash-card lf-dash-metric">
            <small>Saldo disponible en caja</small>
            <strong @class(['lf-dash-value', 'lf-dash-green' => $cash >= 0, 'lf-dash-danger' => $cash < 0])>{{ '$'.number_format($cash, 0, ',', '.') }}</strong>
            <small>Fondos disponibles</small>
        </div>
        <a class="lf-dash-card lf-dash-metric" href="{{ \App\Filament\Admin\Resources\PartnerChargeResource::getUrl('index', [], true, 'admin') }}">
            <small>Cobros pendientes de recaudar</small>
            <strong class="lf-dash-value">{{ '$'.number_format($pending, 0, ',', '.') }}</strong>
            <small>Deudas de los propietarios</small>
        </a>
        <a class="lf-dash-card lf-dash-metric" href="{{ \App\Filament\Admin\Resources\ExpenseResource::getUrl('index', [], true, 'admin') }}">
            <small>Gastos vencidos por pagar</small>
            <strong class="lf-dash-value lf-dash-danger">{{ '$'.number_format($overdue, 0, ',', '.') }}</strong>
            <small>Obligaciones de la comunidad</small>
        </a>
        <a class="lf-dash-card lf-dash-metric" href="{{ \App\Filament\Admin\Resources\ExpenseResource::getUrl('index', [], true, 'admin') }}">
            <small>Cobertura de obligaciones vencidas</small>
            <strong class="lf-dash-value">{{ number_format($coverage, 2, ',', '.') }} %</strong>
            <div class="lf-dash-progress" role="meter" aria-label="Cobertura de obligaciones vencidas" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ max(0, min(100, $coverage)) }}"><i style="width: {{ max(0, min(100, $coverage)) }}%"></i></div>
            <small>Según caja disponible</small>
        </a>
    </div>
</x-filament-widgets::widget>
