@use(App\Domain\Charges\Enums\ChargeStatus)
@use(App\Filament\Owner\Resources\Cobros\MisCobrosResource)
@use(Illuminate\Support\Number)
@use(App\Support\OwnerChargePresentation)

<div class="oc-list">
    <div class="oc-list-head" aria-hidden="true"><span>Concepto</span><span>Vencimiento</span><span>Monto original</span><span>Estado</span><span></span></div>
    @foreach ($records as $charge)
        @php
            $consolidation = MisCobrosResource::consolidationLabel($charge);
        @endphp
        <article class="oc-charge" wire:key="{{ $this->getId() }}.table.records.{{ $charge->getKey() }}">
            <div class="oc-concept"><h3>{{ OwnerChargePresentation::concept($charge) }}</h3>@if ($category = OwnerChargePresentation::category($charge))<p class="oc-muted">{{ $category }}</p>@endif<p class="oc-muted">Cobro #{{ str_pad((string) $charge->id, 3, '0', STR_PAD_LEFT) }}@if ($consolidation) · {{ $consolidation }}@endif</p></div>
            <div class="oc-due"><span class="oc-mobile-label">Vence: </span>{{ $charge->due_date?->format('d/m/Y') ?? 'Sin vencimiento' }}</div>
            <div class="oc-money"><span class="oc-mobile-label">Monto</span>{{ Number::currency($charge->amount, 'CLP', locale: 'es_CL') }}</div>
            <div class="oc-status"><span class="oc-pill">{{ MisCobrosResource::statusLabel($charge->status) }}</span></div>
            <a class="oc-button" href="{{ MisCobrosResource::getUrl('view', ['record' => $charge]) }}" aria-label="Ver detalle del cobro #{{ $charge->id }}">Ver detalle →</a>
        </article>
    @endforeach
</div>
