<x-filament-panels::page>
    @include('filament.assistant.style')

    @php($run = $this->getRecord())
    @php($status = $this->runStatus($run))
    {{-- Relasi result sengaja tidak dimuat, karena model Promo menulis is_active setiap kali dibaca --}}
    @php($proposals = $run->proposals()->with('decidedBy')->orderBy('id')->get())

    <div class="agen">
        <x-filament::section
            heading="Pekerjaan"
            :description="$run->date_from->locale('id')->isoFormat('D MMM YYYY').' sampai '.$run->date_to->locale('id')->isoFormat('D MMM YYYY').', diskon maksimal '.$run->max_discount_percent.'%'"
        >
            <x-slot name="afterHeader">
                <x-filament::badge :color="$status['color']">{{ $status['label'] }}</x-filament::badge>
            </x-slot>

            @include('filament.assistant.run', ['live' => false])

            <div class="agen-blok">
                <h3 class="agen-judul">Catatan server</h3>
                <dl class="agen-rincian">
                    <div><dt>Diminta oleh</dt><dd>{{ $run->user?->name ?? 'Akun dihapus' }}</dd></div>
                    <div><dt>Dikirim</dt><dd>{{ $this->dateTime($run->created_at) }}</dd></div>
                    @if ($run->started_at && $run->finished_at)
                        <div><dt>Lama pekerjaan</dt><dd>{{ (int) $run->started_at->diffInSeconds($run->finished_at) }} detik</dd></div>
                    @endif
                    <div><dt>Model AI</dt><dd>{{ $run->model ?? 'Belum dipanggil' }}</dd></div>
                    <div><dt>Token masuk dan keluar</dt><dd>{{ number_format($run->prompt_tokens, 0, ',', '.') }} dan {{ number_format($run->completion_tokens, 0, ',', '.') }}</dd></div>
                </dl>
            </div>
        </x-filament::section>

        <x-filament::section heading="Usulan dan keputusan">
            @forelse ($proposals as $proposal)
                @php($payload = $proposal->approvedPayload())
                @php($shows = $proposal->targets())
                @php($proposalStatus = $this->proposalStatus($proposal))
                <article class="agen-kartu">
                    <div class="agen-langkah">
                        <h3 class="agen-nama">{{ $payload['name'] }}</h3>
                        <x-filament::badge size="sm" :color="$proposalStatus['color']">{{ $proposalStatus['label'] }}</x-filament::badge>
                        @if ($proposal->decided_at)
                            <span class="agen-redup">{{ $this->dateTime($proposal->decided_at) }}, oleh {{ $proposal->decidedBy?->name ?? 'akun yang sudah dihapus' }}</span>
                        @elseif ($proposal->isAwaitingDecision())
                            <x-filament::link :href="\App\Filament\Pages\Assistant::getUrl()" size="sm">Putuskan di halaman Asisten</x-filament::link>
                        @endif
                    </div>

                    @if ($note = $proposal->failure_reason ?? $proposal->decision_note)
                        <p class="agen-teks">{{ $note }}</p>
                    @endif

                    @include('filament.assistant.proposal-changes')

                    <dl class="agen-rincian">
                        <div><dt>Diskon</dt><dd>{{ $payload['discount_value'] }}%, maksimal Rp{{ number_format($payload['max_discount'], 0, ',', '.') }} per transaksi</dd></div>
                        <div><dt>Kuota</dt><dd>{{ $payload['quota'] }} transaksi</dd></div>
                        <div><dt>Promo berakhir</dt><dd>{{ $this->dateTime($payload['end_date']) }}</dd></div>
                    </dl>

                    <div>
                        <p class="agen-redup">Alasan dari AI, bisa keliru:</p>
                        <p class="agen-teks">{{ $proposal->reason }}</p>
                    </div>

                    <details class="agen-jadwal">
                        <summary>{{ $shows->count() }} jadwal, {{ $shows->unique('movie')->count() }} film</summary>
                        @include('filament.assistant.showtime-table', ['note' => 'Angka dari server saat diusulkan.'])
                    </details>
                </article>
            @empty
                <p class="agen-redup">Tidak ada usulan dari pekerjaan ini.</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-panels::page>
