<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subject ?? $brand['name'] }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f7f9f8;color:#172b24;font-family:Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f7f9f8;">
        <tr>
            <td align="center" style="padding:32px 12px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background-color:#ffffff;border:1px solid #dce5df;border-top:6px solid #1e6432;border-radius:10px;">
                    <tr>
                        <td align="center" style="padding:28px 24px;background-color:#edf4ef;">
                            <img src="{{ $message->embedData($brand['logo'], $brand['logo_name'], $brand['logo_mime']) }}" alt="{{ $brand['name'] }}" width="220" style="display:block;width:auto;max-width:220px;max-height:100px;border:0;">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px 24px;font-size:16px;line-height:1.6;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:20px 24px;border-top:1px solid #dce5df;color:#5d6b63;font-size:12px;line-height:1.6;">
                            {{ $brand['name'] }}
                            <br>Este correo fue generado por la plataforma.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
