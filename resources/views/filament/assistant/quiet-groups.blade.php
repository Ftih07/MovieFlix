{{-- $groups: OccupancyReport::groups() --}}
@foreach ($groups as $group => $shows)
    <details class="agen-jadwal agen-kelompok" wire:ignore.self wire:key="agen-kelompok-{{ $run->id }}-{{ $group }}">
        <summary>Diskon {{ $shows->first()->discountPercent }}%: {{ $shows->count() }} jadwal, {{ $shows->unique('movie')->count() }} film</summary>
        @include('filament.assistant.showtime-table', ['shows' => $shows->map->toEvidence(), 'note' => 'Angka dari server saat halaman ini dibuka.'])
    </details>
@endforeach
