@extends('mail.layout')

@section('content')
    <tr>
        <td style="padding: 24px;">
            <p style="margin: 0 0 8px; font-size: 15px;">Halo {{ $name }},</p>
            <p style="margin: 0 0 20px; font-size: 15px; line-height: 1.5;">{{ $intro }}</p>

            <h1 style="margin: 0 0 12px; font-size: 22px;">{{ $movie }}</h1>
            @include('mail.details')
        </td>
    </tr>
    <tr>
        <td align="center" style="padding: 20px 24px; border-top: 2px dashed #d4d4d8;">
            @if ($qr)
                <img src="{{ $message->embedData($qr, 'qr-tiket.png', 'image/png') }}" width="220" height="220" alt="Kode QR tiket" style="display: block; background: #ffffff;">
            @endif
            <p style="margin: 12px 0 4px; font-size: 13px; color: #52525b;">Kode booking</p>
            <p style="margin: 0; font-size: 18px; font-weight: bold; font-family: 'Courier New', monospace; word-break: break-all;">{{ $code }}</p>
        </td>
    </tr>
    <tr>
        <td style="padding: 0 24px 24px; font-size: 14px; line-height: 1.5; color: #52525b;">
            <p style="margin: 0 0 16px;">Tunjukkan kode QR atau kode booking ini ke petugas pada hari tayang. Satu kode berlaku untuk semua kursi dan snack di pesanan ini, jadi jangan dibagikan ke orang lain.</p>
            <p style="margin: 0; text-align: center;">
                <a href="{{ $ticketsUrl }}" style="display: inline-block; padding: 12px 24px; background: #dc2626; border-radius: 8px; color: #ffffff; font-weight: bold; text-decoration: none;">Lihat tiket di situs</a>
            </p>
        </td>
    </tr>
@endsection
