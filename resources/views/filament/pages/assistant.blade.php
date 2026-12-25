<x-filament-panels::page>
    {{-- CSS panel tidak memuat kelas Tailwind bebas, jadi tata letak kecilnya ditulis di sini --}}
    <style>
        /* minmax(0, ...) supaya tabel yang lebar bergeser sendiri, bukan melebarkan halaman di ponsel */
        .agen { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; }
        .agen-tombol { margin-top: 1rem; }
        .agen-blok + .agen-blok { margin-top: 1.5rem; }
        .agen-judul { font-size: .875rem; font-weight: 600; margin-bottom: .5rem; }
        .agen-redup { font-size: .875rem; opacity: .7; }
        .agen-rencana { list-style: decimal; padding-inline-start: 1.25rem; font-size: .875rem; line-height: 1.6; }
        .agen-langkah { display: flex; flex-wrap: wrap; align-items: baseline; gap: .25rem .75rem; padding: .5rem 0; font-size: .875rem; }
        .agen-langkah + .agen-langkah { border-top: 1px solid rgb(128 128 128 / .2); }
        .agen-langkah > strong { font-weight: 500; }
        .agen-teks { font-size: .875rem; line-height: 1.6; white-space: pre-line; overflow-wrap: anywhere; }
        .agen-angka { display: flex; flex-wrap: wrap; gap: .5rem; }
        .agen-bekerja { order: 1; }
        .agen-kartu { border: 1px solid rgb(128 128 128 / .3); border-radius: .75rem; padding: 1rem; }
        .agen-kartu + .agen-kartu { margin-top: 1rem; }
        .agen-kartu > * + * { margin-top: .75rem; }
        .agen-nama { font-size: 1rem; font-weight: 600; overflow-wrap: anywhere; }
        .agen-rincian { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: .75rem; font-size: .875rem; }
        .agen-rincian dt { opacity: .7; }
        .agen-rincian dd { font-weight: 500; }
        .agen-jadwal > summary { cursor: pointer; font-size: .875rem; font-weight: 500; }
        .agen-langkah > .agen-jadwal { flex-basis: 100%; min-width: 0; }
        .agen-catatan { margin-bottom: 1rem; }
        .agen-kelompok { margin-top: .5rem; }
        .agen-tabel { overflow-x: auto; margin-top: .5rem; }
        .agen-tabel table { width: 100%; font-size: .8125rem; border-collapse: collapse; }
        .agen-tabel :is(th, td) { padding: .375rem .75rem .375rem 0; text-align: start; white-space: nowrap; border-bottom: 1px solid rgb(128 128 128 / .2); }
        .agen-tabel th { font-weight: 500; opacity: .7; }
        .agen-menunggu { display: flex; align-items: center; gap: .5rem; }
        .agen-menunggu svg { width: 1.25rem; height: 1.25rem; }
    </style>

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

                <div class="agen-blok">
                    <p class="agen-teks">“{{ $run->instruction }}”</p>
                    @php($filter = $run->showtimeFilter())
                    @if ($run->coverage || ! $filter->isEmpty())
                        <p class="agen-redup">Cakupan: {{ $this->scopeText($filter) }}</p>
                    @endif
                </div>

                @if ($filter->unmatched)
                    <div class="agen-blok">
                        <x-filament::callout color="warning" icon="heroicon-o-magnifying-glass" heading="Tidak ditemukan di data" :description="'Film atau studio ini tidak ada: '.implode(', ', $filter->unmatched).'. Periksa namanya, lalu kirim lagi instruksinya.'" />
                    </div>
                @endif

                @if ($run->coverage && $refused = $this->refusedText($run))
                    <div class="agen-blok">
                        <x-filament::callout color="warning" icon="heroicon-o-hand-raised" heading="Ada bagian yang tidak dikerjakan" :description="$refused" />
                    </div>
                @endif

                @if ($run->status === \App\Models\AgentRun::QUEUED)
                    <div class="agen-blok agen-redup" role="status">
                        Biasanya mulai dalam 1 menit. Bila lebih lama, pastikan antrean di server sedang berjalan.
                    </div>
                @endif

                @if ($run->status === \App\Models\AgentRun::FAILED)
                    <div class="agen-blok">
                        <x-filament::callout color="danger" icon="heroicon-o-exclamation-triangle" heading="Pekerjaan tidak selesai" :description="$this->failureMessage($run).' Tidak ada usulan yang disimpan.'" />
                    </div>

                    @php($report = $this->currentReport)
                    <div class="agen-blok">
                        <h3 class="agen-judul">Laporan cadangan tanpa AI</h3>
                        @if ($report === null)
                            <p class="agen-redup">Laporannya tidak bisa dihitung. Rinciannya ada di log server.</p>
                        @elseif ($report->showtimes->isEmpty())
                            <p class="agen-redup">Tidak ada jadwal mendatang di periode ini.</p>
                        @else
                            @php($groups = $report->groups())
                            <div class="agen-angka">
                                <x-filament::badge :color="$groups->isEmpty() ? 'gray' : 'warning'">{{ $report->needsPromo()->count() }} jadwal sepi perlu promo</x-filament::badge>
                                <x-filament::badge color="gray">{{ $report->alreadyTargeted()->count() }} sudah punya promo atau usulan</x-filament::badge>
                                <x-filament::badge color="gray">{{ $report->insufficient()->count() }} riwayatnya kurang</x-filament::badge>
                            </div>
                            @if ($groups->isEmpty())
                                <p class="agen-redup agen-kelompok">Tidak ada jadwal lain yang perlu promo di periode ini.</p>
                            @else
                                <p class="agen-redup agen-kelompok">Dihitung server dari riwayat penjualan, dengan diskon yang akan dipakai bila diusulkan. Belum ada promo yang dibuat; kirim lagi instruksinya bila ingin dibuatkan usulan.</p>
                                @include('filament.assistant.quiet-groups')
                            @endif
                        @endif
                    </div>
                @endif

                @if ($run->wasDeclined())
                    <div class="agen-blok">
                        <x-filament::callout color="warning" icon="heroicon-o-hand-raised" heading="Instruksi ini tidak dikerjakan" description="AI menilai isinya bukan tentang mengisi jadwal sepi. Tidak ada usulan yang dibuat. Bila keliru, tulis lebih jelas, misalnya: Isi jadwal sepi minggu depan." />
                    </div>
                @endif

                @if ($run->plan)
                    <div class="agen-blok">
                        <h3 class="agen-judul">Rencana AI</h3>
                        <ol class="agen-rencana">
                            @foreach ($run->plan as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ol>
                    </div>
                @endif

                @if ($run->steps->isNotEmpty() || $run->status === \App\Models\AgentRun::RUNNING)
                    <div class="agen-blok">
                        <h3 class="agen-judul">Langkah yang dikerjakan</h3>
                        @foreach ($run->steps as $step)
                            @php($stepStatus = $this->stepStatus($step))
                            <div class="agen-langkah" wire:key="agen-langkah-{{ $step->id }}">
                                <span class="agen-redup">{{ $step->sequence }}.</span>
                                <strong>{{ $this->stepLabel($step) }}</strong>
                                <x-filament::badge size="sm" :color="$stepStatus['color']">{{ $stepStatus['label'] }}</x-filament::badge>
                                <span class="agen-redup">{{ $this->stepDetail($step) }}</span>
                            </div>
                        @endforeach

                        @if ($run->status === \App\Models\AgentRun::RUNNING)
                            <div class="agen-langkah agen-menunggu agen-redup" role="status">
                                <x-filament::loading-indicator />
                                AI sedang menentukan langkah berikutnya...
                            </div>
                        @endif
                    </div>
                @endif

                @if ($run->coverage)
                    <div class="agen-blok">
                        <h3 class="agen-judul">Hasil menurut hitungan server</h3>
                        <div class="agen-angka">
                            <x-filament::badge :color="$run->coverage['proposed'] ? 'success' : 'gray'">{{ count($run->coverage['proposed']) }} jadwal sepi diusulkan</x-filament::badge>
                            <x-filament::badge :color="$run->coverage['missed'] ? 'warning' : 'gray'">{{ count($run->coverage['missed']) }} belum diusulkan</x-filament::badge>
                            {{-- Run lama belum mencatat angka ini --}}
                            <x-filament::badge color="gray">{{ count($run->coverage['targeted'] ?? []) }} sudah punya promo atau usulan</x-filament::badge>
                            <x-filament::badge color="gray">{{ count($run->coverage['insufficient']) }} riwayatnya kurang</x-filament::badge>
                        </div>
                    </div>
                @endif

                @if ($missedCount = count($run->coverage['missed'] ?? []))
                    @php($groups = $this->missedGroups($run))
                    @php($handled = $missedCount - ($groups?->flatten(1)->count() ?? 0))
                    <div class="agen-blok">
                        <h3 class="agen-judul">Jadwal sepi yang belum diusulkan</h3>
                        @if ($groups === null)
                            <p class="agen-redup">Daftarnya tidak bisa dihitung. Rinciannya ada di log server.</p>
                        @elseif ($groups->isEmpty())
                            <p class="agen-redup">Semuanya tidak perlu promo lagi: sudah diusulkan atau punya promo, sudah terisi, atau sudah mulai.</p>
                        @else
                            <p class="agen-redup">Kirim instruksi baru bila jadwal ini perlu dibuatkan promo.</p>
                            @include('filament.assistant.quiet-groups')
                            @if ($handled > 0)
                                <p class="agen-redup agen-kelompok">{{ $handled }} jadwal lainnya tidak perlu promo lagi: sudah diusulkan atau punya promo, sudah terisi, atau sudah mulai.</p>
                            @endif
                        @endif
                    </div>
                @endif

                @if ($run->summary)
                    <div class="agen-blok">
                        <h3 class="agen-judul">Ringkasan dari AI</h3>
                        <p class="agen-teks">{{ $run->summary }}</p>
                        <p class="agen-redup">Ditulis AI dan bisa keliru. Bila berbeda, ikuti hitungan server.</p>
                    </div>
                @elseif ($run->coverage)
                    <p class="agen-blok agen-redup">Ringkasan dari AI tidak ditampilkan karena isinya tidak sesuai data. Ikuti hitungan server di atas.</p>
                @endif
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
                        @php($shows = collect($proposal->evidence['showtimes']))
                        <div class="agen-langkah" wire:key="agen-keputusan-{{ $proposal->id }}">
                            <strong>{{ $proposal->payload['name'] }}</strong>
                            <x-filament::badge size="sm" :color="$proposalStatus['color']">{{ $proposalStatus['label'] }}</x-filament::badge>
                            <span class="agen-redup">
                                {{ $this->dateTime($proposal->decided_at ?? $proposal->expires_at) }}{{ $proposal->decidedBy ? ', oleh '.$proposal->decidedBy->name : '' }}
                            </span>
                            @if ($note = $proposal->failure_reason ?? $proposal->decision_note)
                                <span class="agen-teks">{{ $note }}</span>
                            @endif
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
