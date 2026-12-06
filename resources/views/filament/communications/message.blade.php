<div>
    {!! \Illuminate\Support\Str::markdown($recipient->communication->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
    @if ($recipient->communication->kind === 'payment_reminder')
        <p>Consulta tus cobros en la sección Finanzas para conocer el saldo vigente.</p>
    @endif
</div>
