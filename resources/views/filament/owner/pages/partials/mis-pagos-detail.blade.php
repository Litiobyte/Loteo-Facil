@use(App\Filament\Owner\Resources\Collections\MyCollectionsResource)
@use(Illuminate\Support\Number)

@include('filament.owner.pages.partials.mis-pagos-styles')
<div class="owner-payments op-detail">
    <p class="op-muted">Pago #{{ $payment->id }} · {{ $payment->collection_date?->format('d/m/Y') }}</p>
    <div class="op-received"><small>Monto recibido</small><strong>{{ Number::currency($payment->amount, 'CLP', locale: 'es_CL') }}</strong></div>
    <dl class="op-detail-grid">
        @foreach ([
            'Método' => MyCollectionsResource::paymentMethodLabel($payment->collection_method),
            'Referencia' => $payment->reference ?? 'Sin referencia',
            'Estado' => MyCollectionsResource::confirmationLabel($payment->confirmation_status),
            'Notas' => $payment->notes ?? 'Sin notas adicionales',
            'Motivo de rechazo' => $payment->rejection_reason ?? '-',
        ] as $label => $value)
            <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
    </dl>
</div>
