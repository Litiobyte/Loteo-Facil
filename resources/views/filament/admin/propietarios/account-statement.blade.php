@php
    $money = fn ($amount) => '$'.\App\Support\ChileanNumber::format($amount);
    $types = ['charge' => 'Cobro', 'payment' => 'Pago recibido', 'allocation' => 'Aplicación', 'historical_adjustment' => 'Ajuste histórico'];
@endphp
<div class="lf-owner-statement">
    <p>Gastos comunes · {{ $ownerName }}</p>
    <p><strong>Saldo pendiente: {{ $money($account['summary']['pending_balance']) }}</strong> · Pagos aplicados: {{ $money($account['summary']['total_applied']) }} · Saldo a favor sin aplicar: {{ $money($account['summary']['credit_balance']) }}</p>
    <div class="lf-account-table-wrap">
        <table>
            <thead><tr><th>Fecha</th><th>Tipo</th><th>Concepto</th><th>Monto</th></tr></thead>
            <tbody>
                @forelse ($account['movements'] as $movement)
                    <tr>
                        <td>{{ $movement['date_label'] ?? $movement['date']?->format('d/m/Y') ?? 'Fecha desconocida' }}</td>
                        <td>{{ $types[$movement['type']] ?? $movement['type'] }}</td>
                        <td>{{ $movement['description'] }}</td>
                        <td>{{ $money($movement['amount']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">Sin movimientos financieros registrados.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="lf-account-note">Los pagos recibidos y sus aplicaciones se muestran por separado; no se suman entre sí. Los aportes de capital por acciones no forman parte de este estado de cuenta.</p>
</div>
