{{-- $result: PromoResult --}}
@php($difference = $result->difference())
@php($playedCount = $result->played()->count())
<div class="agen-kartu" wire:key="agen-hasil-{{ $result->proposal->id }}">
    <div class="agen-langkah">
        <span class="agen-nama">{{ $result->proposal->approvedPayload()['name'] }}</span>
        <span class="agen-redup">Diskon {{ $result->proposal->approvedPayload()['discount_value'] }}%, disetujui {{ $this->dateTime($result->proposal->decided_at) }}</span>
    </div>

    @if ($difference === null)
        <p class="agen-teks">Belum ada jadwal yang tayang, jadi belum bisa dibandingkan dengan rata-ratanya.</p>
    @else
        <p class="agen-redup">{{ $playedCount }} dari {{ $result->shows->count() }} jadwal sudah tayang dan dibandingkan:</p>
        <div class="agen-angka">
            <x-filament::badge color="gray">Terisi {{ $this->decimal($result->occupancy()) }}%</x-filament::badge>
            <x-filament::badge color="gray">Rata-rata 28 hari sebelum diusulkan {{ $this->decimal($result->baseline()) }}%</x-filament::badge>
            <x-filament::badge :color="$difference > 0 ? 'success' : ($difference < 0 ? 'danger' : 'gray')">{{ $difference == 0 ? 'sama dengan rata-rata' : ($difference > 0 ? 'naik ' : 'turun ').$this->decimal(abs($difference)).' poin' }}</x-filament::badge>
        </div>
    @endif

    <dl class="agen-rincian">
        <div><dt>Tiket terjual</dt><dd>{{ $result->sold() }} tiket ({{ $result->soldSinceApproval }} setelah disetujui)</dd></div>
        <div><dt>Memakai promo ini</dt><dd>{{ $result->promoOrders }} transaksi, {{ $result->promoTickets }} tiket</dd></div>
        <div><dt>Total diskon diberikan</dt><dd>Rp{{ number_format($result->discountGiven, 0, ',', '.') }}</dd></div>
    </dl>

    @if ($result->unusable > 0)
        <p class="agen-redup">{{ $result->unusable }} jadwal tidak dihitung karena sudah dihapus atau dipindah.</p>
    @endif

    @if ($result->shows->isNotEmpty())
        <details class="agen-jadwal" wire:ignore.self>
            <summary>Rincian per jadwal</summary>
            <div class="agen-tabel">
                <table>
                    <thead><tr><th>Film</th><th>Studio</th><th>Jadwal</th><th>Kursi terjual</th><th>Terisi</th><th>Rata-rata 28 hari</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($result->shows as $show)
                            <tr>
                                <td>{{ $show['movie'] }}</td>
                                <td>{{ $show['studio'] }}</td>
                                <td>{{ $this->dateTime($show['starts_at']) }}</td>
                                <td>{{ $show['sold'] }} dari {{ $show['capacity'] }}</td>
                                <td>{{ $this->decimal($show['occupancy']) }}%</td>
                                <td>{{ $this->decimal($show['baseline']) }}%</td>
                                <td>{{ $show['played'] ? 'Sudah tayang' : 'Belum tayang' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</div>
