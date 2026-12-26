@extends('mail.layout')

@section('content')
    <tr>
        <td style="padding: 24px;">
            <p style="margin: 0 0 8px; font-size: 15px;">Halo {{ $name }},</p>
            <p style="margin: 0 0 20px; font-size: 15px; line-height: 1.5;">Maaf, tiketmu dibatalkan dan tidak bisa dipakai. {{ $reason }}</p>

            <h1 style="margin: 0 0 12px; font-size: 22px;">{{ $movie }}</h1>
            @include('mail.details')

            <div style="margin-top: 20px; font-size: 15px; line-height: 1.5;">
                @if ($refund)
                    <p style="margin: 0 0 8px;">Uangmu sebesar <strong>{{ $refund }}</strong> akan dikembalikan. Hubungi petugas bioskop dengan menyebut kode di atas.</p>
                @endif
                @if ($points)
                    <p style="margin: 0;">{{ $points }} poin yang kamu pakai sudah kembali ke akunmu.</p>
                @endif
            </div>
        </td>
    </tr>
@endsection
