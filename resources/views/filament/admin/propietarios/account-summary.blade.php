@php
    $account = $this->accountStatement;
    $summary = $account['summary'];
    $money = fn ($amount) => '$'.\App\Support\ChileanNumber::format($amount);
@endphp
@include('filament.admin.propietarios.account-styles')
<aside class="lf-owner-account" aria-label="Estado de cuenta de gastos comunes">
    <div class="lf-account-head">
        <div>
            <h2>Estado de cuenta</h2>
            <p>Gastos comunes · Al {{ now()->format('d/m/Y') }}</p>
        </div>
        <button type="button" class="lf-account-button" wire:click="mountAction('statement')">Ver detalle ↗</button>
    </div>
    <div class="lf-account-body">
        <div class="lf-account-balance">
            <div><span>Saldo pendiente</span><strong>{{ $money($summary['pending_balance']) }}</strong></div>
            <span class="lf-account-status">{{ $summary['pending_balance'] > 0 ? 'Pago pendiente' : 'Al día' }}</span>
        </div>
        <div class="lf-account-metrics">
            <div><span>Total cobrado</span><b>{{ $money($summary['total_charges']) }}</b></div>
            <div><span>Total pagado aplicado</span><b class="lf-account-green">{{ $money($summary['total_applied']) }}</b></div>
        </div>
        <dl>
            <div class="lf-account-line"><dt>Cobros vencidos</dt><dd>{{ $money($account['overdue']) }}</dd></div>
            <div class="lf-account-line"><dt>Por vencer</dt><dd>{{ $money($account['upcoming']) }}</dd></div>
            @if ($account['undated'] > 0)
                <div class="lf-account-line"><dt>Sin fecha de vencimiento</dt><dd>{{ $money($account['undated']) }}</dd></div>
            @endif
            <div class="lf-account-line"><dt>Saldo a favor sin aplicar</dt><dd>{{ $money($summary['credit_balance']) }}</dd></div>
        </dl>
        <h3>Últimos movimientos</h3>
        @forelse ($account['recent'] as $movement)
            <div class="lf-account-movement">
                <span class="lf-account-symbol" aria-hidden="true">{{ $movement['type'] === 'payment' ? '↙' : '↗' }}</span>
                <div class="lf-account-movement-name">
                    <b>{{ $movement['type'] === 'payment' ? 'Pago recibido' : $movement['description'] }}</b>
                    <p>{{ $movement['date_label'] ?? $movement['date']?->format('d/m/Y') ?? 'Fecha desconocida' }}</p>
                </div>
                <strong @class(['lf-account-green' => $movement['type'] === 'payment'])>{{ $money($movement['amount']) }}</strong>
            </div>
        @empty
            <p class="lf-account-note">Sin movimientos financieros registrados.</p>
        @endforelse
        <button type="button" class="lf-account-button lf-account-full" wire:click="mountAction('statement')">Consultar estado de cuenta completo →</button>
        <p class="lf-account-note">Este resumen no incluye aportes por acciones. Los pagos pendientes de aprobación o sin aplicar no reducen la deuda.</p>
    </div>
</aside>
