{{-- $run: AgentRun; $live: di halaman Asisten, dengan jadwal yang dihitung ulang. Di riwayat, langkahnya disertai data --}}
<div class="agen-blok">
    <p class="agen-teks">“{{ $run->instruction }}”</p>
    @php($filter = $run->showtimeFilter())
    @if ($run->coverage || ! $filter->isEmpty())
        <p class="agen-redup">Cakupan: {{ $this->scopeText($filter) }}</p>
    @endif
</div>

@if ($filter->unmatched)
    <div class="agen-blok">
        <x-filament::callout color="warning" icon="heroicon-o-magnifying-glass" heading="Tidak ditemukan di data" :description="'Film, studio, atau tipe studio ini tidak ada: '.implode(', ', $filter->unmatched).'. Periksa namanya, lalu kirim lagi instruksinya.'" />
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

    @if ($live)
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
                @unless ($live)
                    <details class="agen-jadwal">
                        <summary>Data langkah ini, {{ number_format($step->duration_ms, 0, ',', '.') }} milidetik</summary>
                        <p class="agen-redup agen-kelompok">Permintaan AI:</p>
                        <pre class="agen-data">{{ json_encode($step->arguments, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                        <p class="agen-redup agen-kelompok">Jawaban server:</p>
                        <pre class="agen-data">{{ json_encode($step->result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                    </details>
                @endunless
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

@if ($live && $missedCount = count($run->coverage['missed'] ?? []))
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
