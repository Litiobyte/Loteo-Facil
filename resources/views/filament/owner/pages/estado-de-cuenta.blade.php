@use(App\Filament\Owner\Resources\Cobros\MisCobrosResource)
@use(App\Filament\Owner\Resources\Collections\MyCollectionsResource)
@use(App\Models\CommunitySetting)
@use(Illuminate\Support\Number)

<x-filament-panels::page>
    @include('filament.owner.pages.partials.estado-de-cuenta-styles')

    <div class="owner-statement">
        <header class="os-header">
            <div>
                <div class="os-heading">
                    <span class="os-heading-icon"><x-filament::icon icon="heroicon-o-document-text" /></span>
                    <div><h1>Mi estado de cuenta</h1><p class="os-muted">{{ CommunitySetting::displayName() }} · Consulta tus cobros, pagos y saldos</p></div>
                </div>
            </div>
            <button
                type="button"
                class="os-button os-print"
                x-on:click="
                    const root = document.documentElement;
                    const wasDark = root.classList.contains('dark');
                    const restore = () => { if (wasDark) root.classList.add('dark'); };
                    root.classList.remove('dark');
                    window.addEventListener('afterprint', restore, { once: true });
                    setTimeout(() => { window.print(); restore(); }, 50);
                "
            >Imprimir / PDF</button>
        </header>

        <section class="os-panel os-filterbar" aria-label="Filtros de período">
            <div>
                <h2 class="os-filter-title">Período de movimientos</h2>
                <div class="os-ranges">
                    @foreach (['this_month' => 'Este mes', 'last_three_months' => 'Últimos 3 meses', 'last_six_months' => 'Últimos 6 meses', 'this_year' => 'Este año', 'all' => 'Todo'] as $key => $label)
                        <button type="button" wire:click="setQuickFilter('{{ $key }}')" aria-pressed="{{ $quickFilter === $key ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
            </div>
            <div class="os-dates">
                <x-lf-date-range-picker
                    class="os-range"
                    state-from="desde"
                    state-to="hasta"
                    :presets="$rangePresets"
                    :placeholder="__('datepickers.select_dates')"
                />
            </div>
        </section>

        @if (! $statement)
            <p class="os-empty">No hay perfil de propietario asociado.</p>
        @else
            <section class="os-cards" aria-label="Resumen de saldos">
                @foreach ([
                    ['Total por pagar', Number::currency($resumen['pendiente'], 'CLP', locale: 'es_CL'), 'Saldo actual considerando tus pagos registrados', 'heroicon-o-arrow-trending-up'],
                    ['Saldo a favor', Number::currency($resumen['disponible'], 'CLP', locale: 'es_CL'), 'Disponible para futuros cobros', 'heroicon-o-wallet'],
                    ['Pagado en el período', Number::currency($periodPaid, 'CLP', locale: 'es_CL'), 'Pagos registrados en el filtro, sin anulados', 'heroicon-o-check'],
                    ['Total pagado', Number::currency($resumen['pagado'], 'CLP', locale: 'es_CL'), 'Todos tus pagos registrados, sin cancelados', 'heroicon-o-document-text'],
                ] as [$label, $value, $hint, $icon])
                    <article class="os-panel os-metric {{ $loop->first ? 'os-main-metric' : '' }}">
                        <div class="os-metric-top"><span>{{ $label }}</span><span class="os-symbol"><x-filament::icon :icon="$icon" /></span></div>
                        <p class="os-number">{{ $value }}</p><p class="os-small">{{ $hint }}</p>
                    </article>
                @endforeach
            </section>

            <div class="os-mainlayout">
                <div class="os-column">
                    <section class="os-panel">
                        <div class="os-section-head">
                            <div><h2>Mis movimientos</h2><p>Todos tus cobros y pagos · Cobros (+) aumentan la deuda; pagos (−) la reducen.</p></div>
                            <div class="os-ranges os-movement-filters" role="group" aria-label="Tipo de movimiento">
                                @foreach (['all' => 'Todos', 'charge' => 'Cobros', 'payment' => 'Pagos'] as $key => $label)
                                    <button type="button" wire:click="$set('movementType', '{{ $key }}')" aria-pressed="{{ $movementType === $key ? 'true' : 'false' }}">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div class="os-tablewrap">
                            <table class="os-table">
                                <thead><tr><th>Fecha</th><th>Movimiento</th><th>Tipo</th><th class="os-money">Monto</th><th>Efecto sobre la deuda</th><th>Detalle</th></tr></thead>
                                <tbody>
                                    @forelse ($timeline as $event)
                                        @php
                                            $isPayment = $event['type'] === 'payment';
                                            $isNeutral = $event['status'] === 'cancelled' || (float) $event['balance_impact'] === 0.0;
                                            $detailUrl = $isPayment
                                                ? MyCollectionsResource::getUrl('view', ['record' => $event['related_id']])
                                                : MisCobrosResource::getUrl('view', ['record' => $event['related_id']]);
                                        @endphp
                                        <tr class="os-movement-row" wire:key="movement-{{ $event['type'] }}-{{ $event['related_id'] }}">
                                            <td class="os-date">{{ $event['date_label'] ?? $event['date']?->format('d/m/Y') ?? 'Desconocida' }}@if ($event['date'])<div class="os-small">{{ $event['date']->format('H:i') }}</div>@endif</td>
                                            <td><strong>{{ $event['description'] }}</strong>@if ($event['category'] ?? null)<div class="os-small">{{ $event['category'] }}</div>@endif</td>
                                            <td><span class="os-badge {{ $event['type'] === 'payment' ? 'os-good' : 'os-warn' }}">{{ $event['type'] === 'payment' ? 'Pago' : 'Cobro' }}{{ $event['status'] === 'cancelled' ? ' (cancelado)' : '' }}</span></td>
                                            <td class="os-money {{ $isNeutral ? '' : ($isPayment ? 'os-payment-amount' : 'os-charge-amount') }}">{{ $isNeutral ? '' : ($isPayment ? '− ' : '+ ') }}{{ Number::currency($event['amount'], 'CLP', locale: 'es_CL') }}</td>
                                            <td>{{ $isNeutral ? 'Sin efecto (anulado o traspaso)' : ($isPayment ? 'Reduce la deuda' : 'Aumenta la deuda') }}</td>
                                            <td><a class="os-link" href="{{ $detailUrl }}" aria-label="Ver detalle del {{ $isPayment ? 'pago' : 'cobro' }} #{{ $event['related_id'] }}">Ver detalle →</a></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="os-empty">Sin movimientos en el período seleccionado.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="os-pagination">
                            <x-filament::pagination :paginator="$timeline" :page-options="[10, 25, 50, 100]" current-page-option-property="movementsPerPage" />
                        </div>
                        <div class="os-footer"><span>Estos saldos son actuales y no cambian al filtrar el historial.</span><strong>Total por pagar: {{ Number::currency($resumen['pendiente'], 'CLP', locale: 'es_CL') }}</strong></div>
                    </section>
                </div>
                <aside class="os-column">
                    <section class="os-panel">
                        <div class="os-section-head"><div><h2>¿Cómo se calcula mi saldo?</h2><p>Resumen acumulado de tu cuenta hasta hoy</p></div></div>
                        <div class="os-summary">
                            @foreach (['cobrado' => 'Total de cobros registrados', 'pagado' => 'Total pagado', 'disponible' => 'Saldo a favor'] as $key => $label)
                                <div class="os-sumline"><span>{{ $label }}</span><strong>{{ Number::currency($resumen[$key], 'CLP', locale: 'es_CL') }}</strong></div>
                            @endforeach
                            <div class="os-sumline os-final"><span>Saldo pendiente actual</span><strong>{{ Number::currency($resumen['pendiente'], 'CLP', locale: 'es_CL') }}</strong></div>
                            <p class="os-note">Tus pagos registrados reducen el total por pagar. El saldo también contempla los saldos iniciales y ajustes de tu cuenta, que no son pagos. Este resumen es acumulado; el filtro de fechas solo afecta a «Pagado en el período» y a la tabla de movimientos.</p>
                        </div>
                    </section>
                    <section class="os-panel">
                        <div class="os-section-head"><div><h2>Comparación mes a mes</h2><p>Tus cobros y pagos de los últimos tres meses · Independiente del filtro de movimientos.</p></div></div>
                        @php
                            $chartSeries = ['charges' => 'Cobros', 'collections' => 'Pagos'];
                            $chartMax = max(1, collect($monthComparison)->flatMap(fn ($month) => [
                                $month['charges'], $month['collections'],
                            ])->max() ?? 0);
                        @endphp
                        <figure class="os-chart" aria-label="Gráfico de barras verticales de cobros y pagos del propietario">
                            <figcaption class="os-chart-legend">
                                @foreach ($chartSeries as $key => $label)
                                    <span><i class="os-chart-swatch os-series-{{ $key }}" aria-hidden="true"></i>{{ $label }}</span>
                                @endforeach
                            </figcaption>
                            <p class="os-small">Montos en pesos chilenos · Escala común desde cero</p>
                            <div class="os-chart-scroll">
                            <div class="os-chart-plot">
                            @foreach ($monthComparison as $month)
                                <div class="os-chart-month">
                                    <div class="os-chart-bars">
                                    @foreach ($chartSeries as $key => $label)
                                        @php
                                            $value = $month[$key];
                                            $barHeight = round($value / $chartMax * 100, 4);
                                        @endphp
                                        <div class="os-chart-column">
                                            <div class="os-chart-track">
                                                <div class="os-chart-bar os-series-{{ $key }}" style="height: {{ $barHeight }}%;">
                                                    <strong class="os-chart-value">{{ Number::currency($value, 'CLP', locale: 'es_CL') }}</strong>
                                                </div>
                                            </div>
                                            <span class="os-chart-label">{{ $label }}</span>
                                        </div>
                                    @endforeach
                                    </div>
                                    <h3>{{ $month['month'] }}</h3>
                                </div>
                            @endforeach
                            </div>
                            </div>
                        </figure>
                    </section>
                    <section class="os-panel">
                        <div class="os-section-head"><div><h2>¿Necesitas ayuda?</h2><p>Entiende los conceptos de tu estado de cuenta</p></div></div>
                        <div class="os-summary os-help"><p><strong>Cobro:</strong> obligación registrada en tu cuenta.</p><p><strong>Pago:</strong> dinero recibido y registrado.</p><p><strong>Total por pagar:</strong> deuda de tu cuenta después de considerar tus pagos.</p><p><strong>Saldo a favor:</strong> excedente después de cubrir tu deuda.</p></div>
                    </section>
                </aside>
            </div>
        @endif
    </div>
</x-filament-panels::page>
