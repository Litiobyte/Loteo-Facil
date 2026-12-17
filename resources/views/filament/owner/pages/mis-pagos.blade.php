@use(Illuminate\Support\Number)

<x-filament-panels::page>
    @include('filament.owner.pages.partials.mis-pagos-styles')
    <div class="owner-payments">
        <header class="op-heading">
            @include('filament.owner.pages.partials.content-heading', [
                'title' => 'Mis pagos',
                'subtitle' => 'Revisa tus pagos y las referencias registradas.',
                'icon' => \App\Filament\Owner\Resources\Collections\MyCollectionsResource::getNavigationIcon(),
            ])
            <div class="op-heading-actions">
                <a href="{{ \App\Filament\Owner\Resources\Collections\MyCollectionsResource::getUrl('create') }}" class="op-button op-button-primary"><x-filament::icon icon="heroicon-o-plus" /> Enviar pago</a>
                <button type="button" class="op-button" wire:click="exportCsv" wire:loading.attr="disabled" wire:target="exportCsv"><x-filament::icon icon="heroicon-o-arrow-down-tray" /> Exportar CSV</button>
            </div>
        </header>
        <section class="op-metrics" aria-label="Resumen de pagos">
            @foreach ([
                ['Total pagado', $paidTotal, 'Pagos registrados · excluye cancelados', 'heroicon-o-arrow-down-left'],
                ['Total por pagar', $amountDue, 'Saldo actual considerando tus pagos registrados', 'heroicon-o-check'],
                ['Saldo a favor', $availableTotal, 'Excedente después de cubrir tu deuda', 'heroicon-o-banknotes'],
            ] as [$label, $value, $hint, $icon])
                <article class="op-metric">
                    <div class="op-metric-top"><span>{{ $label }}</span><span class="op-symbol"><x-filament::icon :icon="$icon" /></span></div>
                    <strong>{{ Number::currency($value, 'CLP', locale: 'es_CL') }}</strong><small>{{ $hint }}</small>
                </article>
            @endforeach
        </section>
        <section class="op-panel" aria-label="Historial de pagos">
            <div class="op-panel-head"><div><h2>Historial de pagos</h2><p class="op-muted">Consulta el detalle de cada transferencia o abono.</p></div><span class="op-muted">{{ $paymentCount }} pagos registrados</span></div>
            <div class="op-tools" role="group" aria-label="Filtrar pagos">
                @foreach (['all' => 'Todos', 'pending' => 'Pendientes', 'registered' => 'Registrados', 'rejected' => 'Rechazados', 'cancelled' => 'Cancelados'] as $key => $label)
                    <button type="button" wire:click="$set('activeTab', '{{ $key }}')" aria-pressed="{{ $activeTab === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
            {{ $this->table }}
            <div class="op-footer">Los filtros afectan al listado y al CSV, no al resumen acumulado.<span>Montos en CLP</span></div>
        </section>
        <aside class="op-hint"><x-filament::icon icon="heroicon-o-information-circle" /><p>Tus pagos registrados reducen el total por pagar. Los pagos cancelados no se incluyen en el saldo.</p></aside>
    </div>
</x-filament-panels::page>
