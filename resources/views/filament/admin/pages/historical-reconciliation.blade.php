<x-filament-panels::page>
    @include('filament.admin.pages.partials.historical-reconciliation-styles')
    <div class="historical-reconciliation">
        <p class="hr-muted">Importaciones / Conciliación histórica{{ $report ? ' / Resultado' : '' }}</p>
        @if ($report)
            <div class="hr-heading">
                <p>Revisa las diferencias y los antecedentes antes de registrar una decisión.</p>
                <button type="button" class="hr-link" wire:click="newQuery">← Nueva consulta</button>
            </div>
        @else
            <p class="hr-intro">Comprueba si la deuda calculada por el sistema coincide con los saldos informados por la administración anterior, después de importar registros históricos.</p>
        @endif
        <nav class="hr-steps" aria-label="Etapas de conciliación">
            <span @class(['hr-current' => ! $report]) @if (! $report) aria-current="step" @endif><span>1</span>Consulta del propietario</span>
            <span aria-hidden="true">→</span>
            <span @class(['hr-current' => $report]) @if ($report) aria-current="step" @endif><span>2</span>Resultado de conciliación</span>
        </nav>

        @if (! $report)
            <div class="hr-cols">
                <form class="hr-card" wire:submit="consultOwner">
                    <h2>Consultar propietario</h2>
                    <p class="hr-muted">Selecciona el propietario que deseas revisar.</p>
                    {{ $this->form }}
                    <div class="hr-footer">
                        <button class="hr-primary" type="submit" wire:loading.attr="disabled" wire:target="consultOwner">Consultar propietario →</button>
                    </div>
                </form>
                <aside class="hr-card hr-guide">
                    <h2>¿Para qué sirve?</h2>
                    <h3>Comparar saldos</h3>
                    <p>Identifica diferencias entre la deuda actual calculada y la deuda histórica informada.</p>
                    <h3>Reconocer pagos históricos</h3>
                    <p>Registra dinero realmente recibido sin comprobante. Esta operación sí impacta caja.</p>
                    <h3>Clasificar diferencias</h3>
                    <p>Permite registrar una corrección, condonación o diferencia no explicada. Una diferencia no explicada no reduce la deuda.</p>
                    <div class="hr-notice">Consultar no modifica ningún saldo. Todas las decisiones requieren revisión y autorización manual.</div>
                    <small>La consulta muestra el saldo acumulado actual; no reconstruye saldos a una fecha pasada.</small>
                </aside>
            </div>
        @else
            @php
                $breakdown = $report['breakdown'];
                $money = fn ($value) => $value === null ? 'No informada' : '$ '.number_format($value, 2, ',', '.');
                $difference = $breakdown['difference'];
                $balanced = $breakdown['difference_sign'] === 'balanced';
                $maximum = max($breakdown['calculated_debt'], $breakdown['expected_debt'] ?? 0, 1);
                $status = $difference === null ? 'Sin saldo de referencia' : ($balanced ? 'Saldos coincidentes' : 'Diferencia detectada');
            @endphp
            <section wire:key="reconciliation-result-{{ $owner->id }}">
                <div class="hr-heading">
                    <div><h2 class="hr-owner">{{ $owner->nombre_completo }}</h2><small>{{ $owner->rut }} · Resumen acumulado actual</small></div>
                    <span @class(['hr-pill', 'hr-ok' => $balanced, 'hr-neutral' => $difference === null])>{{ $status }}</span>
                </div>
                <div class="hr-grid">
                    @foreach (['calculated_debt' => ['Deuda calculada', 'Según el sistema'], 'expected_debt' => ['Deuda esperada', 'Antecedente informado'], 'difference' => ['Diferencia', 'Calculada menos esperada'], 'available_credit' => ['Crédito disponible', 'Saldo a favor disponible']] as $key => [$label, $hint])
                        <div class="hr-card">
                            <small>{{ $label }}</small>
                            <div @class(['hr-value', 'hr-amber' => $key === 'difference' && $difference !== null && ! $balanced, 'hr-green' => $key === 'difference' && $balanced])>
                                {{ $key === 'difference' && $difference > 0 ? '+' : '' }}{{ $key === 'difference' && $difference === null ? '—' : $money($breakdown[$key]) }}
                            </div>
                            <small>{{ $hint }}</small>
                        </div>
                    @endforeach
                </div>
                <div class="hr-cols hr-section">
                    <div class="hr-card">
                        <h2>Desglose financiero</h2>
                        <p class="hr-muted">Cómo se compone el saldo calculado.</p>
                        <dl>
                            @foreach (['total_charges' => 'Total de cobros emitidos', 'total_applied' => 'Recaudaciones aplicadas', 'total_non_monetary_applied' => 'Aplicaciones no monetarias (sin caja)', 'calculated_debt' => 'Deuda calculada', 'unapplied_collections' => 'Recaudaciones sin aplicar', 'available_credit' => 'Crédito disponible'] as $key => $label)
                                <div class="hr-line"><dt>{{ $label }}</dt><dd>{{ $money($breakdown[$key]) }}</dd></div>
                            @endforeach
                        </dl>
                    </div>
                    <div class="hr-card">
                        <h2>Comparación de saldos</h2>
                        <div class="hr-section">{{ $this->comparisonForm }}</div>
                        <div class="hr-line"><span>Calculada</span><strong>{{ $money($breakdown['calculated_debt']) }}</strong></div>
                        <div class="hr-bar" role="img" aria-label="Deuda calculada: {{ $money($breakdown['calculated_debt']) }}"><span class="hr-bar-calculated" style="width: {{ 100 * $breakdown['calculated_debt'] / $maximum }}%"></span></div>
                        <div class="hr-line"><span>Esperada</span><strong>{{ $money($breakdown['expected_debt']) }}</strong></div>
                        <div class="hr-bar" role="img" aria-label="Deuda esperada: {{ $money($breakdown['expected_debt']) }}"><span style="width: {{ 100 * ($breakdown['expected_debt'] ?? 0) / $maximum }}%"></span></div>
                        <div @class(['hr-notice', 'hr-ok' => $balanced, 'hr-neutral' => $difference === null]) aria-live="polite">
                            @if ($difference === null)
                                Ingresa la deuda esperada para comparar.
                            @elseif ($balanced)
                                Sin diferencia. Los saldos coinciden.
                            @elseif ($difference > 0)
                                Deuda mayor que la esperada. La deuda calculada supera la esperada. Revisa los antecedentes antes de ajustar.
                            @else
                                Deuda menor que la esperada. Revisa cobros y pagos; no corresponde reducirla automáticamente.
                            @endif
                        </div>
                        <h2>Acciones de conciliación</h2>
                        <p class="hr-muted">Toda decisión requiere revisión y autorización manual.</p>
                        <div class="hr-actions">{{ $this->recognizePaymentAction }} {{ $this->classifyDifferenceAction }}</div>
                        <p class="hr-muted">Impacta caja: un pago queda reconocido sin comprobante. La clasificación es una decisión manual del administrador, nunca automática; una diferencia no explicada no reduce deuda.</p>
                    </div>
                </div>
                <div class="hr-card hr-section">
                    <h2>Evidencias y verificaciones</h2>
                    <div class="hr-evidence hr-section">
                        @foreach (['pending_verification' => 'Pendientes de verificación', 'recognized_collections' => 'Pagos reconocidos sin comprobante', 'unexplained_differences' => 'Diferencias no explicadas'] as $key => $label)
                            <div><small>{{ $label }}</small><div class="hr-value">{{ $breakdown[$key]['count'] }}</div><small>{{ $money($breakdown[$key]['amount']) }}</small></div>
                        @endforeach
                    </div>
                </div>
                <div class="hr-card hr-section" x-data="{ tab: 'history' }">
                    <div class="hr-tabs" role="tablist" aria-label="Historial y auditoría">
                        @foreach (['history' => 'Historial de decisiones', 'adjustments' => 'Ajustes sin imputación mensual', 'audit' => 'Auditoría'] as $tab => $label)
                            <button type="button" role="tab" id="hr-tab-{{ $tab }}" aria-controls="hr-panel-{{ $tab }}" :aria-selected="tab === '{{ $tab }}'" :tabindex="tab === '{{ $tab }}' ? 0 : -1" :class="{ 'hr-active': tab === '{{ $tab }}' }" @click="tab = '{{ $tab }}'" @keydown.arrow-right.prevent="tab = '{{ ['history' => 'adjustments', 'adjustments' => 'audit', 'audit' => 'history'][$tab] }}'; $nextTick(() => $el.parentElement.querySelector('[tabindex=\'0\']').focus())" @keydown.arrow-left.prevent="tab = '{{ ['history' => 'audit', 'adjustments' => 'history', 'audit' => 'adjustments'][$tab] }}'; $nextTick(() => $el.parentElement.querySelector('[tabindex=\'0\']').focus())">{{ $label }}</button>
                        @endforeach
                    </div>
                    <div id="hr-panel-history" role="tabpanel" aria-labelledby="hr-tab-history" x-show="tab === 'history'">
                        @forelse ($report['reconciliations'] as $record)
                            <article class="hr-line hr-record">
                                <div><strong>#{{ $record['id'] }} · {{ $record['kind'] === 'payment_recognition' ? 'Reconocimiento de pago' : 'Clasificación de diferencia' }}</strong><p class="hr-muted">{{ $record['source'] }} · Autorizante #{{ $record['authorized_by'] }} · {{ $record['cutoff_date'] ?? 'Sin corte informado' }}</p></div>
                                <span @class(['hr-pill', 'hr-ok' => $record['status'] === 'reconciled'])>{{ $record['status'] === 'reconciled' ? 'Conciliado' : 'Pendiente de verificación' }}</span>
                            </article>
                        @empty
                            <p class="hr-empty">No hay decisiones registradas.</p>
                        @endforelse
                    </div>
                    <div id="hr-panel-adjustments" role="tabpanel" aria-labelledby="hr-tab-adjustments" x-show="tab === 'adjustments'" x-cloak>
                        <p class="hr-muted">Las fechas de precisión anual o desconocida no se asignan a un mes arbitrario.</p>
                        @forelse ($breakdown['monthly_unattributed']['items'] as $item)
                            <div class="hr-line"><span>#{{ $item['id'] }} · {{ $item['source'] }}<br><small>{{ $item['year'] ?? 'Año desconocido' }} · {{ $item['precision'] === 'year' ? 'Precisión anual' : 'Precisión desconocida' }}</small></span><strong>{{ $money($item['amount']) }}</strong></div>
                        @empty
                            <p class="hr-empty">No hay ajustes sin imputación mensual.</p>
                        @endforelse
                    </div>
                    <div id="hr-panel-audit" role="tabpanel" aria-labelledby="hr-tab-audit" x-show="tab === 'audit'" x-cloak>
                        <p class="hr-muted">Comparaciones guardadas al autorizar cada operación; no representan una reconstrucción retrospectiva.</p>
                        @forelse ($report['reconciliations'] as $record)
                            <article class="hr-audit">
                                <strong>Registro #{{ $record['id'] }} · Autorizante #{{ $record['authorized_by'] }}</strong>
                                <p class="hr-muted">Fuente: {{ $record['source'] }} · {{ $record['cutoff_date'] ?? 'Sin corte informado' }}</p>
                                <dl>
                                    @foreach (['calculated_debt' => 'Deuda antes de la decisión', 'expected_debt' => 'Deuda esperada', 'difference' => 'Diferencia registrada', 'final_calculated_debt' => 'Deuda tras la decisión'] as $key => $label)
                                        <div class="hr-line"><dt>{{ $label }}</dt><dd>{{ $money($record[$key]) }}</dd></div>
                                    @endforeach
                                </dl>
                                @if (isset($record['summary']['collection_id']))
                                    <small>Recaudación #{{ $record['summary']['collection_id'] }} · Reconocida sin comprobante</small>
                                @endif
                                @if (isset($record['summary']['adjustment_id']))
                                    <small>Ajuste histórico #{{ $record['summary']['adjustment_id'] }} · Sin impacto en caja</small>
                                @endif
                            </article>
                        @empty
                            <p class="hr-empty">No hay operaciones para auditar.</p>
                        @endforelse
                    </div>
                </div>
            </section>
        @endif
        <p class="hr-muted hr-section">Comunidad: {{ $community->community_name }} · Resumen acumulado actual; la fecha de corte se registra como antecedente, no reconstruye un saldo retrospectivo.</p>
    </div>
</x-filament-panels::page>
