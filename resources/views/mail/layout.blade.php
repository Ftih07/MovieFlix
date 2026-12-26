{{-- Gaya ditulis di tiap elemen dan tata letaknya memakai tabel, karena banyak aplikasi email mengabaikan CSS lain --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $movie }}</title>
</head>
<body style="margin: 0; padding: 0; background: #f4f4f5; color: #18181b; font-family: Arial, Helvetica, sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #f4f4f5;">
    <tr>
        <td align="center" style="padding: 24px 12px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 480px; background: #ffffff; border-radius: 12px;">
                <tr>
                    <td style="padding: 20px 24px; background: #dc2626; border-radius: 12px 12px 0 0; color: #ffffff; font-size: 18px; font-weight: bold;">
                        {{ config('app.name') }}
                    </td>
                </tr>
                @yield('content')
            </table>
            <p style="margin: 16px 0 0; font-size: 12px; color: #71717a;">Email ini dikirim otomatis untuk pesanan tiketmu.</p>
        </td>
    </tr>
</table>
</body>
</html>
