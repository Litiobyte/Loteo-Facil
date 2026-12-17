@use(App\Domain\Charges\Enums\ChargeStatus)
@use(App\Filament\Owner\Pages\EstadoDeCuenta)
@use(App\Filament\Owner\Resources\Cobros\MisCobrosResource)
@use(App\Support\ChileanNumber)
@use(App\Support\OwnerChargePresentation)
@use(Illuminate\Support\Number)

<x-filament-panels::page>
    @include('filament.owner.pages.partials.cobro-detalle-styles')
    <div class="owner-charge-detail">
        <header class="cd-heading">
            <div>
                <h1>{{ OwnerChargePresentation::concept($charge) }}</h1>
                @if ($charge->expense?->category?->name && $charge->charge_type === 'distribution')
                    <p class="cd-muted">{{ $charge->expense->category->name }}</p>
                @endif
            </div>
            <x-filament::button tag="a" :href="MisCobrosResource::getUrl()" color="gray" outlined icon="heroicon-o-arrow-left">Volver a mis cobros</x-filament::button>
        </header>

        <section class="cd-metrics" aria-label="Resumen de mi cobro">
            @foreach ([
                ['Monto de mi cobro', $charge->amount, 'Asignado a mi participación', 'heroicon-o-wallet'],
                ['Mis pagos aplicados', $charge->collection_applied_amount, 'Pagos confirmados para este cobro', 'heroicon-o-banknotes'],
                ['Saldo pendiente', in_array($charge->status, [ChargeStatus::Cancelled, ChargeStatus::Consolidated], true) ? 0 : $charge->remaining_amount, 'Pendiente de este cobro', 'heroicon-o-clock'],
            ] as [$label, $amount, $hint, $icon])
                <x-filament::section :class="$loop->last ? ((float) $amount > 0 ? 'cd-metric cd-pending' : 'cd-metric cd-highlight') : 'cd-metric'">
                    <div class="cd-metric-label"><span>{{ $label }}</span><x-filament::icon :icon="$icon" class="cd-icon" /></div>
                    <strong class="cd-value">{{ Number::currency($amount, 'CLP', locale: 'es_CL') }}</strong>
                    <p class="cd-muted">{{ $hint }}</p>
                </x-filament::section>
            @endforeach
        </section>

        <div class="cd-status">
            <x-filament::badge :color="MisCobrosResource::statusColor($charge->status)">{{ MisCobrosResource::statusLabel($charge->status) }}</x-filament::badge>
            @if ($charge->due_date)
                <span>Vencimiento: <strong>{{ $charge->due_date->format('d/m/Y') }}</strong></span>
            @endif
            @if ((float) $charge->non_monetary_applied_amount > 0)
                <span>Ajustes aplicados (no son pagos): <strong>{{ Number::currency($charge->non_monetary_applied_amount, 'CLP', locale: 'es_CL') }}</strong></span>
            @endif
        </div>

        <aside class="cd-notice">
            <div>
                <strong>{{ $charge->status === ChargeStatus::Consolidated ? 'Este saldo se trasladó a otro cobro' : ($charge->status === ChargeStatus::Cancelled ? 'Este cobro está cancelado' : 'Tu saldo, siempre en contexto') }}</strong>
                <p class="cd-muted">{{ $charge->status === ChargeStatus::Consolidated ? 'No significa que haya sido pagado. El saldo pendiente se consulta en el cobro que lo agrupa.' : 'Consulta tu estado de cuenta para ver el total por pagar, tus pagos y cualquier saldo a favor.' }}</p>
                @if ($label = MisCobrosResource::consolidationLabel($charge))
                    <p>{{ $label }}</p>
                @endif
            </div>
            <x-filament::button tag="a" :href="EstadoDeCuenta::getUrl()" icon="heroicon-o-arrow-right" icon-position="after">Ver mi estado de cuenta</x-filament::button>
        </aside>

        @if ($charge->charge_type === 'distribution' && $charge->expense)
            <div class="cd-columns">
                <x-filament::section heading="¿De dónde viene este cobro?" icon="heroicon-o-document-text">
                    <dl class="cd-fields">
                        <div><dt>Gasto asociado</dt><dd>{{ $charge->expense->title }}</dd></div>
                        @if ($charge->expense->expense_date)
                            <div><dt>Fecha del gasto</dt><dd>{{ $charge->expense->expense_date->format('d/m/Y') }}</dd></div>
                        @endif
                        @if ($charge->expense->category?->name)
                            <div class="cd-wide"><dt>Categoría</dt><dd>{{ $charge->expense->category->name }}</dd></div>
                        @endif
                        <div class="cd-wide"><dt>Método de distribución</dt><dd><x-filament::badge color="success">{{ $participation['method'] }}</x-filament::badge></dd></div>
                    </dl>
                    <div class="cd-total"><span class="cd-muted">Gasto total de la comunidad</span><strong>{{ Number::currency($charge->expense->amount, 'CLP', locale: 'es_CL') }}</strong></div>
                    <p class="cd-muted">{{ $participation['explanation'] }}</p>
                </x-filament::section>
                <x-filament::section heading="¿Cómo se calculó mi cobro?" icon="heroicon-o-calculator">
                    <dl class="cd-fields cd-bases">
                        @if ($participation['base'] !== null)
                            <div><dt>{{ $participation['baseLabel'] }}</dt><dd>{{ $participation['base'] }}</dd></div>
                        @endif
                        @if ($participation['total'] !== null)
                            <div><dt>{{ $participation['totalLabel'] }}</dt><dd>{{ $participation['total'] }}</dd></div>
                        @endif
                    </dl>
                    @if ($charge->percentage_applied !== null)
                        <div class="cd-proportion"><span>Mi proporción del gasto</span><strong>{{ ChileanNumber::format($charge->percentage_applied) }} %</strong></div>
                        <progress class="cd-progress" max="100" value="{{ $charge->percentage_applied }}" aria-label="Mi proporción del gasto">{{ ChileanNumber::format($charge->percentage_applied) }} %</progress>
                    @endif
                    <div class="cd-formula">
                        <div><strong>Monto que me corresponde</strong>
                            @if ($participation['base'] !== null && $participation['total'] !== null)
                                <p class="cd-muted">{{ Number::currency($charge->expense->amount, 'CLP', locale: 'es_CL') }} × ({{ $participation['base'] }} ÷ {{ $participation['total'] }})</p>
                            @endif
                        </div>
                        <strong>{{ Number::currency($charge->amount, 'CLP', locale: 'es_CL') }}</strong>
                    </div>
                    <p class="cd-muted cd-explanation">{{ $charge->calculation_type === \App\Domain\Expenses\Enums\ExpenseDistributionType::Manual ? $participation['explanation'] : 'Se utiliza tu participación registrada al emitir el cobro, no la actual. El porcentaje mostrado puede estar redondeado y el monto incluye el ajuste de redondeo de la distribución.' }}</p>
                </x-filament::section>
            </div>
        @elseif ($charge->charge_type === 'balance_consolidation')
            <x-filament::section heading="Cobros que componen este saldo" icon="heroicon-o-document-duplicate">
                <p class="cd-muted">Este cobro agrupa saldos pendientes de cobros anteriores. No corresponde a un gasto nuevo.</p>
                @foreach ($charge->consolidationLinks as $link)
                    @if ($source = $sourceCharges->get($link->source_charge_id))
                        <div class="cd-history-row">
                            <x-filament::link :href="MisCobrosResource::getUrl('view', ['record' => $source])">{{ OwnerChargePresentation::concept($source) }}</x-filament::link>
                            <strong>{{ Number::currency($link->transferred_amount, 'CLP', locale: 'es_CL') }}</strong>
                        </div>
                    @endif
                @endforeach
            </x-filament::section>
        @elseif ($charge->charge_type === 'opening_balance')
            <x-filament::section heading="Origen de este cobro" icon="heroicon-o-document-text">
                <p>Corresponde a un saldo anterior registrado al iniciar tu estado de cuenta. No es la distribución de un gasto nuevo.</p>
            </x-filament::section>
        @endif

        @livewire(\App\Livewire\DocumentManager::class, [
            'entity' => $charge,
            'moduleKey' => 'finanzas',
            'readOnly' => true,
        ], key('owner-charge-documents-'.$charge->id))

        <x-filament::section heading="Mis pagos aplicados a este cobro" icon="heroicon-o-clock" collapsible>
            @forelse ($charge->allocations as $allocation)
                <div class="cd-history-row">
                    <div><strong>{{ $allocation->payment->collection_date->format('d/m/Y') }}</strong>
                        <p class="cd-muted">{{ $allocation->payment->collection_method->getLabel() }}@if (filled($allocation->payment->reference)) · {{ $allocation->payment->reference }}@endif</p>
                    </div>
                    <strong>{{ Number::currency($allocation->amount, 'CLP', locale: 'es_CL') }}</strong>
                </div>
            @empty
                <p class="cd-muted">No hay pagos confirmados desglosados para este cobro. Consulta tu estado de cuenta para revisar el saldo actualizado.</p>
            @endforelse
        </x-filament::section>
        <x-filament::section heading="Información adicional" icon="heroicon-o-information-circle" collapsible collapsed>
            <dl class="cd-fields">
                <div><dt>Número de cobro</dt><dd>#{{ str_pad((string) $charge->id, 3, '0', STR_PAD_LEFT) }}</dd></div>
                @if ($charge->created_at)
                    <div><dt>Fecha de registro</dt><dd>{{ $charge->created_at->format('d/m/Y · H:i') }}</dd></div>
                @endif
            </dl>
        </x-filament::section>
    </div>
</x-filament-panels::page>
