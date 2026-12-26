Halo {!! $name !!},

Maaf, tiketmu dibatalkan dan tidak bisa dipakai. {!! $reason !!}

{!! $movie !!}
@foreach ($details as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach

@if ($refund)
Uangmu sebesar {!! $refund !!} akan dikembalikan. Hubungi petugas bioskop dengan menyebut kode di atas.
@endif
@if ($points)
{!! $points !!} poin yang kamu pakai sudah kembali ke akunmu.
@endif
