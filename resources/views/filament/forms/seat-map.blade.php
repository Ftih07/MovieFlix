{{-- CSS panel tidak memuat kelas Tailwind bebas, jadi gayanya ditulis di sini --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <style>
        .denah-gulir { overflow-x: auto; padding-bottom: .75rem; }
        .denah { width: max-content; margin-inline: auto; display: grid; gap: .25rem; }
        .denah-baris { display: flex; gap: .25rem; }
        .denah button { width: 2.25rem; height: 2.25rem; flex: none; border-radius: .5rem .5rem .125rem .125rem; font-size: .6875rem; font-weight: 700; }
        .denah .denah-kursi { background: rgb(220 38 38); color: rgb(255 255 255); }
        .denah .denah-lorong { border: 1px dashed rgb(128 128 128 / .5); }
        .denah .denah-garis { border: 1px solid rgb(128 128 128 / .3); border-radius: .375rem; font-weight: 500; }
        .denah button:hover { opacity: .8; }
        .denah button:focus-visible { outline: 2px solid currentColor; outline-offset: 2px; }
        .denah-layar { margin: 0 0 .5rem 2.5rem; padding: .25rem; border-radius: 50% 50% 0 0 / 100% 100% 0 0; background: rgb(128 128 128 / .25); text-align: center; font-size: .75rem; }
        .denah-alat { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-bottom: 1rem; font-size: .875rem; }
        .denah-redup { font-size: .875rem; opacity: .7; margin-bottom: 1rem; }
    </style>

    <div
        x-data="{
            map: $wire.$entangle(@js($getStatePath())),
            maxRows: @js(\App\Models\SeatLayout::MAX_ROWS),
            maxColumns: @js(\App\Models\SeatLayout::MAX_COLUMNS),
            get columns() { return this.map[0]?.length ?? 0 },
            get seats() { return this.map.join('').replaceAll('0', '').length },
            {{-- Penomorannya harus sama dengan SeatLayout::label() --}}
            get rows() {
                let used = 0
                return this.map.map((line) => {
                    if (! line.includes('1')) return { letter: '', seats: [...line].map(() => null) }
                    const letter = String.fromCharCode(65 + used++)
                    let number = 0
                    return { letter, seats: [...line].map((cell) => cell === '1' ? letter + (++number) : null) }
                })
            },
            put(line, column, value) { return line.slice(0, column) + value + line.slice(column + 1) },
            toggleSeat(row, column) {
                this.map = this.map.map((line, i) => i === row ? this.put(line, column, line[column] === '1' ? '0' : '1') : line)
            },
            toggleRow(row) {
                this.map = this.map.map((line, i) => i === row ? (line.includes('1') ? '0' : '1').repeat(this.columns) : line)
            },
            toggleColumn(column) {
                const value = this.map.some((line) => line[column] === '1') ? '0' : '1'
                this.map = this.map.map((line) => this.put(line, column, value))
            },
            addRow() { this.map = [...this.map, this.map.at(-1)] },
            removeRow() { this.map = this.map.slice(0, -1) },
            addColumn() { this.map = this.map.map((line) => line + '1') },
            removeColumn() { this.map = this.map.map((line) => line.slice(0, -1)) },
        }"
    >
        <p class="denah-redup">Ketuk kotak untuk mengubah kursi menjadi lorong, atau sebaliknya. Ketuk nomor di atas atau huruf di kiri untuk mengubah satu kolom atau satu baris sekaligus.</p>

        <div class="denah-alat">
            <x-filament::button size="sm" color="gray" x-on:click="addRow()" x-bind:disabled="map.length >= maxRows">+ Baris</x-filament::button>
            <x-filament::button size="sm" color="gray" x-on:click="removeRow()" x-bind:disabled="map.length <= 1">- Baris</x-filament::button>
            <x-filament::button size="sm" color="gray" x-on:click="addColumn()" x-bind:disabled="columns >= maxColumns">+ Kolom</x-filament::button>
            <x-filament::button size="sm" color="gray" x-on:click="removeColumn()" x-bind:disabled="columns <= 1">- Kolom</x-filament::button>
            <strong x-text="seats + ' kursi'" aria-live="polite"></strong>
        </div>

        <div class="denah-gulir">
            <div class="denah">
                <div class="denah-layar">Layar</div>
                <div class="denah-baris">
                    <button type="button" class="denah-garis" style="visibility: hidden" tabindex="-1" aria-hidden="true"></button>
                    <template x-for="column in columns" :key="column">
                        <button type="button" class="denah-garis" x-text="column" x-on:click="toggleColumn(column - 1)" x-bind:aria-label="'Ubah kolom ' + column"></button>
                    </template>
                </div>
                <template x-for="(row, i) in rows" :key="i">
                    <div class="denah-baris">
                        <button type="button" class="denah-garis" x-text="row.letter || '-'" x-on:click="toggleRow(i)" x-bind:aria-label="'Ubah baris ' + (i + 1)"></button>
                        <template x-for="(seat, j) in row.seats" :key="j">
                            <button
                                type="button"
                                x-text="seat"
                                x-on:click="toggleSeat(i, j)"
                                x-bind:class="seat ? 'denah-kursi' : 'denah-lorong'"
                                x-bind:aria-label="seat ? 'Kursi ' + seat : 'Lorong baris ' + (i + 1) + ' kolom ' + (j + 1)"
                            ></button>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </div>
</x-dynamic-component>
