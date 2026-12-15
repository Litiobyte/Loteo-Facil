<x-filament-widgets::widget>
    @include('filament.admin.widgets.dashboard.styles')
    <section class="lf-dash-card" wire:poll.60s="refreshData">
        <header class="lf-dash-head"><div><h2>Gastos por categoría</h2><small>Composición del gasto · últimos {{ $months }} meses</small></div></header>
        @if ($total > 0)
            <div class="lf-dash-body lf-dash-category-layout">
                <svg class="lf-dash-donut" viewBox="0 0 220 220" role="img" aria-label="Distribución de gastos por categoría">
                    @foreach ($rows as $row)
                        <circle cx="110" cy="110" r="80" pathLength="100" stroke="{{ $row['color'] }}" stroke-width="30" stroke-dasharray="{{ $row['percent'] }} {{ 100 - $row['percent'] }}" stroke-dashoffset="{{ -$row['offset'] }}" transform="rotate(-90 110 110)" fill="none">
                            <title>{{ $row['name'] }}: {{ '$'.number_format($row['total'], 0, ',', '.') }} ({{ number_format($row['percent'], 1, ',', '.') }}%)</title>
                        </circle>
                    @endforeach
                    <text x="110" y="102" font-size="11" text-anchor="middle">Total gastos</text>
                    <text x="110" y="125" font-size="15" font-weight="700" text-anchor="middle">{{ '$'.number_format($total, 0, ',', '.') }}</text>
                </svg>
                <div>
                    @foreach ($rows as $row)
                        <div class="lf-dash-category-row"><i style="background: {{ $row['color'] }}"></i><div>{{ $row['name'] }}<small>{{ number_format($row['percent'], 1, ',', '.') }}%</small></div><b>{{ '$'.number_format($row['total'], 0, ',', '.') }}</b></div>
                    @endforeach
                </div>
            </div>
        @else
            <p class="lf-dash-empty">No hay gastos registrados en el período seleccionado.</p>
        @endif
    </section>
</x-filament-widgets::widget>
