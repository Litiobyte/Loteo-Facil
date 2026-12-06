@extends('mail.layout')

@section('content')
    <h1 style="margin:0 0 20px;color:#0b2e57;font-size:24px;">{{ $recipient->communication->subject }}</h1>
    <p>Estimado/a {{ $recipient->propietario->nombre_completo }}:</p>
    {!! \Illuminate\Support\Str::markdown($recipient->communication->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
    @if ($recipient->communication->kind === 'payment_reminder')
        <p>Saldo calculado el {{ $calculatedAt->format('d/m/Y H:i') }}.</p>
        <p>Saldo pendiente: {{ $balance['pending_amount'] }}<br>Saldo vencido: {{ $balance['overdue_amount'] }}</p>
    @endif
    <p><a href="{{ route('filament.owner.resources.communications.index') }}" style="color:#1e6432;font-weight:bold;">Ver comunicados en el portal de propietarios</a></p>
    <img src="{{ route('communications.pixel', ['token' => $recipient->token]) }}" width="1" height="1" alt="">
@endsection
