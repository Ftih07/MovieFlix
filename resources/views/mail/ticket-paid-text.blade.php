Halo {!! $name !!},

{!! $intro !!}

{!! $movie !!}
@foreach ($details as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach

Kode booking: {!! $code !!}

Tunjukkan kode booking ini ke petugas pada hari tayang. Satu kode berlaku untuk semua kursi dan snack di pesanan ini, jadi jangan dibagikan ke orang lain.

Lihat tiket di situs: {!! $ticketsUrl !!}
