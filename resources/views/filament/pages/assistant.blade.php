<x-filament-panels::page>
    @include('filament.assistant.style')

    @php($run = $this->latestRun)

    <div class="agen">
        @unless (config('agent.enabled'))
            <x-filament::callout color="warning" icon="heroicon-o-pause-circle" heading="Asisten sedang dimatikan" description="Instruksi baru belum bisa dikirim." />
        @endunless

        <form wire:submit="start">
            {{ $this->form }}

            <div class="agen-tombol">
                <x-filament::button type="submit" icon="heroicon-o-sparkles" wire:target="start" :disabled="! config('agent.enabled') || $run?->isActive()">
                    {{ $run?->isActive() ? 'Asisten sedang bekerja' : 'Jalankan asisten' }}
                </x-filament::button>
            </div>
        </form>

        @if ($this->pendingProposals->isNotEmpty())
            {{-- Selama asisten bekerja, langkahnya tampil lebih dulu --}}
            <div @class(['agen-bekerja' => $run?->isActive()])>
                <x-filament::section
                    :heading="'Usulan menunggu keputusan ('.$this->pendingProposals->count().')'"
                    description="Jadwal di usulan ini tidak diusulkan lagi sampai Anda memutuskan atau waktunya habis."
                >
                    @foreach ($this->pendingProposals as $proposal)
                        @php($payload = $proposal->payload)
                        @php($shows = collect($proposal->evidence['showtimes']))
                        <article class="agen-kartu" wire:key="agen-usulan-{{ $proposal->id }}">
                            <h3 class="agen-nama">{{ $payload['name'] }}</h3>

                            @if ($warning = $this->nameWarning($proposal))
                                <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle" heading="Periksa nama promonya" :description="$warning.' Penonton bisa salah paham.'" />
                            @endif

                            <dl class="agen-rincian">
                                <div><dt>Diskon</dt><dd>{{ $payload['discount_value'] }}%, maksimal Rp{{ number_format($payload['max_discount'], 0, ',', '.') }} per transaksi</dd></div>
                                <div><dt>Kuota</dt><dd>{{ $payload['quota'] }} transaksi</dd></div>
                                <div><dt>Promo berakhir</dt><dd>{{ $this->dateTime($payload['end_date']) }}</dd></div>
                                <div><dt>Putuskan sebelum</dt><dd>{{ $this->dateTime($proposal->expires_at) }}</dd></div>
                            </dl>

                            <div>
                                <p class="agen-redup">Alasan dari AI, bisa keliru:</p>
                                <p class="agen-teks">{{ $proposal->reason }}</p>
                            </div>

                            <details class="agen-jadwal" wire:ignore.self>
                                <summary>{{ $shows->count() }} jadwal, {{ $shows->unique('movie')->count() }} film</summary>
                                @include('filament.assistant.showtime-table', ['note' => 'Angka dari server saat diusulkan, dan diperiksa lagi saat Anda menyetujui.'])
                            </details>

                            <div class="agen-angka">
                                {{ ($this->approveAction)(['proposal' => $proposal->id]) }}
                                {{ ($this->editAction)(['proposal' => $proposal->id]) }}
                                {{ ($this->rejectAction)(['proposal' => $proposal->id]) }}
                            </div>
                        </article>
                    @endforeach
                </x-filament::section>
            </div>
        @endif

        @if ($run)
            @php($status = $this->runStatus($run))

            {{-- Elemen tersendiri, supaya pembaruan otomatis berhenti begitu run selesai --}}
            @if ($run->isActive())
                <div wire:poll.2s wire:key="agen-poll-{{ $run->id }}" hidden></div>
            @endif

            <x-filament::section
                heading="Pekerjaan terakhir"
                :description="$run->date_from->locale('id')->isoFormat('D MMM YYYY').' sampai '.$run->date_to->locale('id')->isoFormat('D MMM YYYY').', diskon maksimal '.$run->max_discount_percent.'%'"
            >
                <x-slot name="afterHeader">
                    @if ($run->started_at && $run->finished_at)
                        <span class="agen-redup">{{ (int) $run->started_at->diffInSeconds($run->finished_at) }} detik</span>
                    @endif
                    <x-filament::badge :color="$status['color']">{{ $status['label'] }}</x-filament::badge>
                </x-slot>

                @include('filament.assistant.run', ['live' => true])
            </x-filament::section>
        @endif

        @if ($this->promoResults?->isNotEmpty() ?? true)
            <div class="agen-bekerja">
                <x-filament::section heading="Hasil promo" description="Penjualan di jadwal promo yang terakhir disetujui. Hanya tiket lunas yang dihitung.">
                    @if ($this->promoResults === null)
                        <p class="agen-redup">Hasilnya tidak bisa dihitung. Rinciannya ada di log server.</p>
                    @else
                        @if ($this->isSimulated)
                            <x-filament::callout class="agen-catatan" color="warning" icon="heroicon-o-beaker" heading="Simulasi" description="Basis data ini berisi penjualan fiktif, dan pembeli fiktifnya tidak memakai promo. Angka di bawah hanya contoh tampilan, bukan dampak promo." />
                        @endif
                        @foreach ($this->promoResults as $result)
                            @include('filament.assistant.promo-result')
                        @endforeach
                        <p class="agen-redup agen-kelompok">Naik atau turun bukan bukti pengaruh promo. Film, hari libur, dan hal lain juga berpengaruh.</p>
                    @endif
                </x-filament::section>
            </div>
        @endif

        @if ($this->decidedProposals->isNotEmpty())
            <div class="agen-bekerja">
                <x-filament::section heading="Keputusan terakhir">
                    @foreach ($this->decidedProposals as $proposal)
                        @php($proposalStatus = $this->proposalStatus($proposal))
                        @php($shows = $proposal->targets())
                        <div class="agen-langkah" wire:key="agen-keputusan-{{ $proposal->id }}">
                            <strong>{{ $proposal->approvedPayload()['name'] }}</strong>
                            <x-filament::badge size="sm" :color="$proposalStatus['color']">{{ $proposalStatus['label'] }}</x-filament::badge>
                            <span class="agen-redup">
                                {{ $this->dateTime($proposal->decided_at ?? $proposal->expires_at) }}{{ $proposal->decidedBy ? ', oleh '.$proposal->decidedBy->name : '' }}
                            </span>
                            @if ($note = $proposal->failure_reason ?? $proposal->decision_note)
                                <span class="agen-teks">{{ $note }}</span>
                            @endif
                            @include('filament.assistant.proposal-changes')
                            <details class="agen-jadwal" wire:ignore.self>
                                <summary>{{ $shows->count() }} jadwal, {{ $shows->unique('movie')->count() }} film</summary>
                                <div class="agen-tabel">
                                    <table>
                                        <thead><tr><th>Film</th><th>Studio</th><th>Jadwal</th></tr></thead>
                                        <tbody>
                                            @foreach ($shows as $show)
                                                <tr>
                                                    <td>{{ $show['movie'] }}</td>
                                                    <td>{{ $show['studio'] }}</td>
                                                    <td>
                                                        @if ($proposal->status === \App\Models\AgentProposal::EXECUTED)
                                                            <x-filament::link :href="route('booking.show', $show['id'])" target="_blank" size="sm">{{ $this->dateTime($show['starts_at']) }}</x-filament::link>
                                                        @else
                                                            {{ $this->dateTime($show['starts_at']) }}
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                    @if ($proposal->status === \App\Models\AgentProposal::EXECUTED)
                                        <p class="agen-redup">Buka jadwalnya untuk melihat halaman pilih kursi. Diskonnya tampil di langkah berikutnya, setelah masuk.</p>
                                    @endif
                                </div>
                            </details>
                        </div>
                    @endforeach
                </x-filament::section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
