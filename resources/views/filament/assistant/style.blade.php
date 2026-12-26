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
    .agen-data { max-height: 20rem; overflow: auto; margin-top: .25rem; padding: .75rem; border-radius: .5rem; background: rgb(128 128 128 / .1); font-size: .75rem; line-height: 1.5; }
    .agen-diubah { flex-basis: 100%; }
    .agen-ubahan { list-style: disc; padding-inline-start: 1.25rem; font-size: .875rem; line-height: 1.6; overflow-wrap: anywhere; }
    .agen-menunggu { display: flex; align-items: center; gap: .5rem; }
    .agen-menunggu svg { width: 1.25rem; height: 1.25rem; }
</style>
