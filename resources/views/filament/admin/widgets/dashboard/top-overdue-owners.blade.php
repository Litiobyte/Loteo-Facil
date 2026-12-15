<x-filament-widgets::widget>
    @include('filament.admin.widgets.dashboard.styles')
    <section class="lf-dash-card" wire:poll.60s>
        <header class="lf-dash-head"><div><h2>Mayores saldos vencidos</h2><small>5 propietarios para priorizar</small></div></header>
        @forelse ($rows as $row)
            <a class="lf-dash-owner" href="{{ \App\Filament\Resources\Propietarios\PropietarioResource::getUrl('edit', ['record' => $row['propietario_id']], true, 'admin') }}">
                <div class="lf-dash-line">
                    <span class="lf-dash-owner-name" title="{{ $row['propietario_nombre'] }}">{{ $row['propietario_nombre'] }}</span>
                    <strong class="lf-dash-amount">{{ '$'.number_format($row['overdue_total'], 0, ',', '.') }}</strong>
                </div>
                <div class="lf-dash-progress lf-dash-overdue-bar"><i style="width: {{ $max > 0 ? $row['overdue_total'] / $max * 100 : 0 }}%"></i></div>
            </a>
        @empty
            <p class="lf-dash-empty">No hay propietarios con deuda vencida actualmente.</p>
        @endforelse
        <footer class="lf-dash-foot"><a class="lf-dash-link" href="{{ \App\Filament\Admin\Resources\PartnerChargeResource::getUrl('index', [], true, 'admin') }}">Revisar todos los cobros →</a></footer>
    </section>
</x-filament-widgets::widget>
