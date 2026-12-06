@extends('mail.layout')

@section('content')
    @if ($greeting)
        <h1 style="margin:0 0 20px;color:#0b2e57;font-size:24px;">{{ $greeting }}</h1>
    @endif
    @foreach ($introLines as $line)
        <p>{{ $line }}</p>
    @endforeach
    @if ($actionText)
        <table role="presentation" cellpadding="0" cellspacing="0" style="margin:28px 0;">
            <tr>
                <td bgcolor="#1e6432" style="border-radius:6px;background-color:#1e6432;">
                    <a href="{{ $actionUrl }}" style="display:inline-block;padding:14px 24px;color:#ffffff;background-color:#1e6432;border-radius:6px;font-weight:bold;text-decoration:none;">{{ $actionText }}</a>
                </td>
            </tr>
        </table>
    @endif
    @foreach ($outroLines as $line)
        <p>{{ $line }}</p>
    @endforeach
    @if ($actionText)
        <p style="color:#5d6b63;font-size:12px;overflow-wrap:anywhere;">
            Si el botón no funciona, copia y pega este enlace en tu navegador:
            <br><a href="{{ $actionUrl }}" style="color:#0b2e57;word-break:break-all;">{{ $actionUrl }}</a>
        </p>
    @endif
@endsection
