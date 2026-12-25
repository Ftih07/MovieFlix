<x-filament-panels::page>
    {{-- CSS panel tidak memuat kelas Tailwind bebas, jadi tata letak kecilnya ditulis di sini --}}
    <style>
        .agen { display: grid; gap: 1.5rem; }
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
                </div>

                @if ($run->status === \App\Models\AgentRun::QUEUED)
                    <div class="agen-blok agen-redup" role="status">
                        Biasanya mulai dalam 1 menit. Bila lebih lama, pastikan antrean di server sedang berjalan.
                    </div>
                @endif

                @if ($run->status === \App\Models\AgentRun::FAILED)
                    <div class="agen-blok">
                        <x-filament::callout color="danger" icon="heroicon-o-exclamation-triangle" heading="Pekerjaan tidak selesai" :description="$this->failureMessage($run).' Tidak ada usulan yang disimpan.'" />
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

                @if ($run->summary)
                    <div class="agen-blok">
                        <h3 class="agen-judul">Ringkasan dari AI</h3>
                        <p class="agen-teks">{{ $run->summary }}</p>
                        <p class="agen-redup">Ditulis AI dan bisa keliru. Bila berbeda, ikuti hitungan server.</p>
                    </div>
                @endif
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
