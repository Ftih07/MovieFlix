{{-- $shows: daftar jadwal dengan bentuk ShowtimeOccupancy::toEvidence(); $note: keterangan asal angkanya --}}
<div class="agen-tabel">
    <table>
        <thead><tr><th>Film</th><th>Studio</th><th>Jadwal</th><th>Harga</th><th>Kursi terjual</th><th>Rata-rata 28 hari</th></tr></thead>
        <tbody>
            @foreach ($shows as $show)
                <tr>
                    <td>{{ $show['movie'] }}</td>
                    <td>{{ $show['studio'] }}</td>
                    <td>{{ $this->dateTime($show['starts_at']) }}</td>
                    <td>Rp{{ number_format($show['price'], 0, ',', '.') }}</td>
                    <td>{{ $show['sold'] }} dari {{ $show['capacity'] }}</td>
                    <td>{{ str_replace('.', ',', (string) $show['baseline']) }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="agen-redup">{{ $note }}</p>
</div>
