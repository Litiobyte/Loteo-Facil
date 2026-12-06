<div>
    <h3>{{ $communication->subject }}</h3>
    <div>{!! \Illuminate\Support\Str::markdown($communication->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
    <p>{{ count($rows) }} propietarios seleccionados. Cada correo se envía de forma individual.</p>
    <p>La cobranza se recalcula al enviar; si ya no existe deuda, se omite. Una apertura detectada no acredita lectura.</p>
    <table>
        <thead>
            <tr><th>Propietario</th><th>Correo</th><th>Estado</th><th>Pendiente</th><th>Vencido</th><th>Último recordatorio</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['email'] ?? 'Sin correo' }}</td>
                    <td>{{ $row['status'] }}</td>
                    <td>{{ $row['pending_amount'] ?? '—' }}</td>
                    <td>{{ $row['overdue_amount'] ?? '—' }}</td>
                    <td>{{ $row['last_reminded_at'] ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
