<x-filament-widgets::widget>
    @include('filament.admin.widgets.dashboard.styles')
    <section class="lf-dash-card" wire:poll.30s>
        <header class="lf-dash-head"><h2>Estado de la comunidad</h2><a class="lf-dash-link" href="{{ \App\Filament\Resources\Propietarios\PropietarioResource::getUrl('index', [], true, 'admin') }}">Ver propietarios →</a></header>
        <div class="lf-dash-body">
            <div class="lf-dash-community">
                <div><small>Socios activos</small><strong class="lf-dash-value">{{ $active_owners_count }}</strong></div>
                <div><small>Socios al día</small><strong class="lf-dash-value lf-dash-green">{{ $owners_on_time_count }}</strong></div>
                <div><small>Con saldo pendiente</small><strong class="lf-dash-value lf-dash-warning">{{ $delinquent_owners_count }}</strong><small>{{ $morosos }} morosos · {{ $pendientes_no_vencidos }} con cobros por vencer</small></div>
                <div><small>Superficie equivalente</small><strong class="lf-dash-value">{{ $area }}</strong><small>{{ $areaDescription }}</small></div>
            </div>
            <div class="lf-dash-line lf-dash-compliance"><small>Cumplimiento de pagos · socios al día</small><b>{{ number_format($compliance, 1, ',', '.') }} %</b></div>
            <div class="lf-dash-progress" role="meter" aria-label="Socios al día" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $compliance }}"><i style="width: {{ $compliance }}%"></i></div>
        </div>
    </section>
</x-filament-widgets::widget>
