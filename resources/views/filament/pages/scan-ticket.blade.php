<x-filament-panels::page>
    {{-- CSS panel tidak memuat kelas Tailwind bebas, jadi tata letak kecilnya ditulis di sini --}}
    <style>
        .pindai { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; align-items: start; }
        @media (min-width: 64rem) { .pindai { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .pindai-hasil { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.5rem; scroll-margin-top: 5rem; }
        .pindai-kamera { max-width: 31.25rem; margin-inline: auto; overflow: hidden; }
        /* Tombol dan pilihan kamera dibuat pustaka pemindai tanpa gaya */
        .pindai-kamera :is(button, select) { margin: .25rem; padding: .5rem 1rem; border: 1px solid rgb(128 128 128 / .4); border-radius: .5rem; font-size: .875rem; font-weight: 500; max-width: 100%; }
        .pindai-kamera :is(select, option) { color: rgb(17 24 39); background: rgb(255 255 255); }
        .pindai-redup { font-size: .875rem; opacity: .7; }
        .pindai-kamera + .pindai-redup { margin-top: 1rem; text-align: center; }
        .pindai .fi-callout-heading { font-size: 1.25rem; font-weight: 700; }
        .pindai-rincian { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: .75rem; margin-top: 1rem; font-size: .875rem; overflow-wrap: anywhere; }
        .pindai-rincian dt { opacity: .7; }
        .pindai-rincian dd { font-weight: 600; }
        .pindai-rincian .pindai-kursi { font-size: 1.25rem; font-weight: 700; }
        .pindai-snack { display: flex; justify-content: space-between; align-items: center; gap: .75rem; padding: .75rem 0; font-size: .875rem; }
        .pindai-snack + .pindai-snack { border-top: 1px solid rgb(128 128 128 / .2); }
    </style>

    <div class="pindai">
        <x-filament::section heading="Arahkan QR tiket ke kamera">
            <div wire:ignore>
                <div id="reader" class="pindai-kamera"></div>
                <p class="pindai-redup">Tiket diperiksa otomatis begitu QR terbaca.</p>
            </div>
        </x-filament::section>

        <div class="pindai-hasil" id="hasil-pindai">
            <x-filament::section heading="Hasil pemeriksaan">
                @if ($scanResult)
                    <x-filament::callout
                        :color="$scanStatus === 'success' ? 'success' : 'danger'"
                        :icon="$scanStatus === 'success' ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle'"
                        :heading="$scanResult['message']"
                    />

                    @isset($scanResult['movie'])
                        <dl class="pindai-rincian">
                            <div><dt>Film</dt><dd>{{ $scanResult['movie'] }}</dd></div>
                            <div><dt>Jadwal</dt><dd>{{ $scanResult['show'] }}</dd></div>
                            <div><dt>Studio</dt><dd>{{ $scanResult['studio'] }}</dd></div>
                            <div><dt>Pemesan</dt><dd>{{ $scanResult['user'] }}</dd></div>
                            <div><dt>Kursi</dt><dd class="pindai-kursi">{{ $scanResult['seats'] }}</dd></div>
                        </dl>
                    @endisset
                @else
                    <p class="pindai-redup">Belum ada tiket yang dipindai.</p>
                @endif
            </x-filament::section>

            @if ($snackItems !== null)
                <x-filament::section heading="Pesanan snack">
                    @forelse ($snackItems as $item)
                        <div class="pindai-snack" wire:key="snack-{{ $item['id'] }}">
                            <strong>{{ $item['quantity'] }}x {{ $item['name'] }}</strong>

                            @if ($item['claimed'])
                                <x-filament::badge color="success">Sudah diserahkan</x-filament::badge>
                            @else
                                <x-filament::button size="sm" wire:click="claimSingleSnack({{ $item['id'] }})" wire:target="claimSingleSnack({{ $item['id'] }})">
                                    Serahkan
                                </x-filament::button>
                            @endif
                        </div>
                    @empty
                        <p class="pindai-redup">Tidak ada pesanan snack.</p>
                    @endforelse
                </x-filament::section>
            @endif
        </div>
    </div>

    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
    <script>
        document.addEventListener('livewire:initialized', () => {
            let lastCode = '';
            let lastSeenAt = 0;

            function onScanSuccess(code) {
                // QR yang masih di depan kamera terbaca berkali-kali; baru diperiksa lagi setelah 4 detik tidak terlihat
                const now = Date.now();
                const stillThere = code === lastCode && now - lastSeenAt < 4000;
                lastCode = code;
                lastSeenAt = now;

                if (stillThere) {
                    return;
                }

                new Audio('https://assets.mixkit.co/active_storage/sfx/2869/2869-preview.mp3').play().catch(() => {});

                // Di ponsel hasilnya ada di bawah kamera
                @this.processScan(code).then(() => {
                    document.getElementById('hasil-pindai').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            }

            new Html5QrcodeScanner('reader', { fps: 10, qrbox: { width: 250, height: 250 } }, false).render(onScanSuccess);
        });
    </script>
</x-filament-panels::page>
