@use(Illuminate\Support\Number)

<x-filament-panels::page>
    @include('filament.owner.pages.partials.mis-cobros-styles')

    <div class="owner-charges">
        <header class="oc-heading">
            @include('filament.owner.pages.partials.content-heading', [
                'title' => 'Mis cobros',
                'subtitle' => 'Revisa tus obligaciones, vencimientos y montos pendientes.',
                'icon' => \App\Filament\Owner\Resources\Cobros\MisCobrosResource::getNavigationIcon(),
            ])
            <button type="button" class="oc-button" wire:click="exportCsv" wire:loading.attr="disabled" wire:target="exportCsv">
                <x-filament::icon icon="heroicon-o-arrow-down-tray" /> Exportar CSV
            </button>
        </header>

        <section class="oc-metrics" aria-label="Resumen de cobros">
            @foreach ([
                ['Total por pagar', $pendingBalance, 'Saldo actual considerando tus pagos registrados', 'heroicon-o-exclamation-circle'],
                ['Total emitido', $issuedTotal, 'Incluye cobros consolidados del historial', 'heroicon-o-document-text'],
                ['Total pagado', $paidTotal, 'Pagos registrados, sin cancelados', 'heroicon-o-check'],
                ['Saldo a favor', $creditBalance, 'Excedente después de cubrir tu deuda', 'heroicon-o-banknotes'],
            ] as [$label, $value, $hint, $icon])
                <article class="oc-metric {{ $loop->first ? 'oc-warning' : '' }}">
                    <div class="oc-metric-top"><span>{{ $label }}</span><span class="oc-symbol"><x-filament::icon :icon="$icon" /></span></div>
                    <strong>{{ Number::currency($value, 'CLP', locale: 'es_CL') }}</strong><small>{{ $hint }}</small>
                </article>
            @endforeach
        </section>

        @if ($hasConsolidated)
            <div class="oc-note"><x-filament::icon icon="heroicon-o-information-circle" /><p><strong>Sobre tus cobros anteriores:</strong> algunos figuran como <strong>consolidados</strong>. Esto significa que su saldo fue trasladado o agrupado en otro registro; no significa necesariamente que hayan sido pagados.</p></div>
        @endif

        <section class="oc-panel" aria-label="Listado de cobros">
            <div class="oc-panel-head"><div><h2>Detalle de mis cobros</h2><p class="oc-muted">Los montos son los originales de cada cobro, no tu deuda actual. Tus pagos se descuentan del total por pagar.</p></div><span class="oc-muted">{{ $chargeCount }} cobros registrados</span></div>
            <div class="oc-tools" aria-label="Filtrar cobros">
                @foreach (['all' => 'Todos', 'consolidated' => 'Consolidados'] as $key => $label)
                    <button type="button" wire:click="$set('activeTab', '{{ $key }}')" aria-pressed="{{ $activeTab === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            {{ $this->table }}
            <div class="oc-footer">Los filtros afectan al listado y al CSV, no al resumen acumulado.<span>Montos en CLP</span></div>
        </section>
    </div>
</x-filament-panels::page>
