# CLAUDE.md

Cinaptic (sampai 26 Des 2026 bernama MovieFlix): aplikasi tiket untuk satu bioskop kecil. Sedang dikembangkan untuk GDGoC IPB Tech League 2026 dengan tambahan agen AI operasional. **Repositori ini publik.**

- Rancangan agen: `docs/AGENT.md` (per 25 Des 2026 agen sudah bisa berjalan dari kode, halaman Asisten sudah bisa menerima instruksi serta menyetujui dan menolak usulan)
- Rencana dan pembagian kerja: `docs/PLAN.md`
- Celah keamanan dan bug: `docs/private/SECURITY.md` (hanya lokal, tidak ada di Git)

## Stack

Versi dari berkas lock:

| Bagian | Versi |
|---|---|
| PHP | ^8.3, CI memakai 8.4 |
| Laravel | 12.78.0 |
| Filament / Livewire | 5.12.7 / 4.4.13 |
| Inertia Laravel / React | 2.0.22 / 2.0.3 |
| React / TypeScript | 19.0.0 / 5.7.3 |
| Tailwind / Vite | 4.0.8 / 6.4.6 |
| Pest / Pint | 3.8.6 / 1.33.0 |
| midtrans-php / Socialite | 2.6.2 / 5.30.0 |

## Struktur

| Lokasi | Isi |
|---|---|
| `routes/web.php`, `auth.php`, `settings.php` | Semua rute; tidak ada `api.php` |
| `app/Http/Controllers/BookingController.php` | Kursi, makanan, harga, checkout, Midtrans, snack menyusul |
| `app/Http/Controllers/WebhookController.php` | Notifikasi Midtrans; awalan `SNCK-` berarti snack menyusul (`snack_orders`) |
| `app/Services/PromoService.php` | Hitung promo dan poin, termasuk yang ditahan pesanan belum dibayar; mutasi poin |
| `app/Services/MidtransConfig.php` | Kunci dan mode Midtrans untuk server, serta kunci klien dan URL Snap untuk browser |
| `app/Services/SeatService.php` | Denah kursi, kursi terisi, sisa kursi per jadwal, dan `reserve()` untuk menyimpan booking beserta tiketnya |
| `app/Services/DemoSales.php` | Pola jadwal dan penjualan fiktif, dipakai `DemoSeeder` dan `cinaptic:demo-daily` |
| `app/Services/BookingPaymentService.php` | Satu-satunya tempat status pembayaran tiket berubah: hasil dari Midtrans, tombol lunas di panel, booking yang kedaluwarsa, dan pesanan di jadwal yang dibatalkan. Juga yang mengabari pembeli saat booking menjadi lunas atau batal |
| `app/Services/ShowtimeService.php` | Mengubah dan membatalkan jadwal di panel, lalu mengabari pembeli yang sudah lunas |
| `app/Mail/` | `TicketPaid` (e-tiket dengan QR berisi `booking_code`, juga saat jadwalnya diubah) dan `BookingCanceled`. Dikirim lewat `app/Services/BuyerMail.php`; tampilannya di `resources/views/mail/` |
| `app/Services/SnackOrderService.php` | Pesanan snack: validasi, harga dari tabel `products`, dan pelunasan snack menyusul |
| `app/Services/PreviousPage.php` | Halaman tujuan setelah masuk dan keluar; menolak alamat di luar situs |
| `app/Services/AccountService.php` | Pembeli menghapus akunnya sendiri: ditolak bila masih ada pesanan berjalan; bila pernah memesan, data pribadinya dihapus tetapi barisnya tetap ada |
| `app/Services/SocialLoginService.php` | Aturan akun untuk login Google dan Facebook; aktif hanya bila kuncinya terisi |
| `app/Services/Agent/` | Kode agen: antarmuka `LlmClient` dan `OpenAiCompatibleClient` (Ollama dan Gemini), `PeriodResolver`, `OccupancyService` untuk jadwal sepi, `ToolRegistry` dan `Tools/`, `InstructionCheck` yang menyaring instruksi di luar tugas dan yang hanya ingin melihat, `InstructionFilter` yang membaca batasan film, studio atau tipenya, dan hari dari instruksi (hasilnya `ShowtimeFilter`), `RunStarter` yang menerima instruksi dan membatasi jumlahnya, `AgentRunner` yang menjaga urutan dan batas run, `ProposalExecutor` yang membuat promo setelah admin menyetujui, `ProposalEdit` yang memeriksa isian tombol Ubah, `PromoName` yang menolak nama promo menyesatkan, `TextGuard` yang menolak angka dan klaim keliru di alasan dan ringkasan AI, dan `PromoResults` yang menghitung penjualan jadwal target setelah promonya disetujui; pengaturannya di `config/agent.php` |
| `app/Jobs/RunAgent.php` | Menjalankan `AgentRunner` di antrean |
| `app/Models/` | 21 model; `Booking`, `Promo`, `Post`, `PostComment`, `AgentProposal` punya event |
| `app/Filament/Resources/<Nama>/` | 15 resource: `Schemas/`, `Tables/`, `Pages/`. `AgentRuns` (Riwayat Asisten) hanya bisa dibaca |
| `app/Filament/Resources/SeatLayouts/` | Template Denah: editor kursi dan lorong yang bisa dipakai beberapa studio |
| `app/Filament/Pages/ScanTicket.php` | Halaman pindai: menerima tiket lunas hanya pada hari tayangnya, lalu menyerahkan snack; tiket yang sudah terpakai tetap menampilkan snacknya |
| `app/Filament/Concerns/DescribesAgentRuns.php` | Kalimat status run, langkah, dan usulan; dipakai halaman Asisten dan Riwayat Asisten. Tampilan bersamanya di `resources/views/filament/assistant/` |
| `app/Filament/Pages/Assistant.php` | Halaman Asisten: formulir instruksi, rencana, langkah, dan ringkasan run terakhir milik admin itu, daftar jadwal yang dilewatkan AI atau laporan cadangan tanpa AI bila run gagal, kartu semua usulan yang menunggu dengan tombol Setujui, Ubah, dan Tolak, serta hasil lima promo terakhir dari agen (ditandai "Simulasi" di basis data demo) |
| `deploy.sh` | Memperbarui situs di server dari branch `deploy`, yang dirakit job `deploy` di `.github/workflows/tests.yml` setelah test di `main` lulus. Jangan mengubah branch itu langsung |
| `app/Console/Commands/` | `cinaptic:demo-accounts`, `cinaptic:reset-demo`, dan `cinaptic:demo-daily` yang menambah jadwal dan penjualan demo tanpa menghapus |
| `database/seeders/DemoSeeder.php` | Data fiktif; pakai ini untuk demo |
| `resources/js/pages/` | Halaman Inertia; nama berkas = nama di `Inertia::render` |
| `resources/js/pages/Privacy.tsx` | Kebijakan Privasi di `/privacy`, dipakai Google untuk login sosial. Perbarui bila data yang disimpan atau layanan luarnya berubah |
| `resources/js/components/ShowtimeList.tsx` | Daftar jadwal di halaman film, dengan saringan tipe dan nama studio serta sisa kursi |
| `resources/js/layouts/MainLayout.tsx` | Layout situs penonton |
| `resources/js/types/index.ts` | Tipe bersama |

Situs penonton memakai React dan Inertia. Panel `/admin` memakai Filament; jangan campur keduanya.

## Perintah

```bash
composer dev                  # server, antrean, dan Vite
php artisan config:clear      # WAJIB sebelum test, lihat Jebakan
php artisan test              # 1183 test, sekitar 1,5 menit
php artisan test --filter=NamaTest
npm run build
vendor/bin/pint --test        # cek gaya PHP
npx eslint .                  # cek tanpa mengubah berkas
npx prettier --check resources/
npx tsc --noEmit
```

- `npm run lint` dan `npm run format` **mengubah** berkas.
- `DemoSeederTest` dan `DemoDailyTest` menjalankan seeder sekali per proses lalu memakai barisnya bersama (`seedDemo()` di `tests/Pest.php`), jadi waktunya harus sama: 25 Des 2026 pukul 12.00. Di image Sail, `XDEBUG_MODE=off` mempercepat semua test.
- Keadaan awal 25 Des 2026: test, build, dan eslint lulus. Pint gagal, Prettier menemukan 12 berkas, dan `tsc` memberi 11 error. Jangan menambah pelanggaran baru.

## Konvensi

- Teks antarmuka dan komentar memakai Bahasa Indonesia. Nama kelas, variabel, dan tabel memakai bahasa Inggris.
- Uang adalah rupiah bulat. `subtotal_amount` dan kolom diskon bertipe desimal; `total_amount` integer.
- Status booking: `pending`, `paid`, `failed`, `expired`, `canceled`. `expired` berarti tidak dibayar dalam 20 menit. `canceled` berarti jadwalnya dibatalkan, atau pembayaran masuk setelah kursinya terjual ke orang lain, jadi uangnya harus dikembalikan manual.
- Kode kursi: huruf baris dan nomor kursi (`A1`). Ambil dari `Studio::seatRows()` atau `seatCodes()`: menurut template denahnya (`seat_layouts`), atau 10 kursi per baris dari `studios.capacity` bila tanpa template. Lorong tidak memakan nomor, dan baris tanpa kursi tidak memakan huruf.
- Resource Filament baru mengikuti pembagian `Schemas/`, `Tables/`, `Pages/`.
- Kode baru yang bisa dites wajib punya test Pest di `tests/Feature/`.
- Rapikan hanya berkas yang memang Anda ubah.

## Jebakan di kode

**Test bisa menghapus basis data sungguhan.** Test memakai `RefreshDatabase` dengan SQLite di memori dari `phpunit.xml`. Bila konfigurasi sedang di-*cache*, pengaturan itu diabaikan dan test memakai basis data di `.env`. Selalu jalankan `config:clear` dulu.

**Promo mengaktifkan dirinya sendiri** (`app/Models/Promo.php:45-70`). Event `retrieved` dan `saving` menimpa `is_active` dari tanggal selesai dan kuota.
- Promo tidak bisa disimpan sebagai draf atau dimatikan manual. Usulan agen harus di tabel sendiri.
- Membaca promo bisa menulis ke basis data. `Promo::pluck('id')` bahkan mematikan promonya, karena event itu berjalan tanpa tanggal selesai; pakai `toBase()->pluck('id')`.

**Promo bertarget jadwal butuh `$showtime`.** `PromoService::calculate()` tanpa jadwal tidak pernah memakai promo dengan `targets_showtimes = true`. Jangan menilai target dari ada tidaknya baris di `promo_showtime`; jadwal yang dihapus ikut menghapus barisnya.
- `rule_type` baru harus ditambah ke `SUPPORTED_RULES` **dan** `evaluatePromo()`. Selain itu promonya tidak berlaku.
- `specific_movie_id`, `new_user_only`, dan `buy_x_get_y` ada di basis data tetapi belum didukung.
- `specific_day` memakai hari pembelian, bukan hari tayang.
- Diskon persentase dihitung dari tiket dan makanan. Promo tidak digabung; diskon terbesar yang dipakai.

**Efek lunas ada di event `updated` milik `Booking`** (`app/Models/Booking.php:39-57`).
- Ubah status lewat model. `Booking::where(...)->update()` melewati pemotongan kuota dan poin.
- `Booking::create(['status' => 'paid'])` juga tidak memicunya. `DemoSeeder` sengaja membuat `pending` lalu mengubahnya.
- Panel tidak punya halaman buat pesanan; kursi, promo, dan poin hanya diperiksa oleh checkout.

**Isi usulan agen dibaca lewat `approvedPayload()` dan `targets()`.** `payload` dan `evidence` adalah usulan asli dari AI; bila admin mengubahnya, isi yang berlaku ada di `final_payload` dan jadwalnya bisa lebih sedikit.

**`studios.capacity` mengikuti template denahnya.** Event `saving` milik `Studio` dan `saved` milik `SeatLayout` mengisinya, jadi jangan mengubahnya lewat kueri. Formulir panel menolak denah yang menghilangkan kursi yang sudah dipesan (`SeatService::heldOutside()`). Penomoran di `SeatLayout::label()` ditulis lagi dengan JavaScript di `resources/views/filament/forms/seat-map.blade.php`; ubah keduanya bersamaan.

**Checkout tiket harus lewat `SeatService::reserve()`.** Urutan kuncinya jadwal, akun, lalu promo berkuota, semuanya sebelum `SELECT` biasa di transaksi itu, dan jangan memanggil layanan luar di sana. Harga, poin, dan promo dihitung di dalamnya. SQLite tidak bisa membuktikan urutan ini; bila diubah, uji ulang dengan proses bersamaan di MySQL.

**Poin dan kuota promo ditahan oleh booking `pending`**, tanpa kolom tambahan: sisa yang bisa dipakai adalah saldo atau kuota dikurangi yang dipakai booking `pending`, dan baru dipotong saat lunas. Untuk memilih promo yang bisa dipakai pembeli, pakai `Promo::available()`, bukan `is_active`.
- Poin hangus 6 bulan setelah didapat, tanpa cron: panggil `PromoService::expirePoints()` sebelum saldo ditampilkan atau dipakai. Poin yang ditahan booking `pending` belum dihanguskan.

**Status pembayaran tiket harus lewat `BookingPaymentService`.** Kuncinya sama dengan `reserve()` dan juga harus menjadi kueri pertama; tanpa kunci itu, uji di MySQL menjual kursi yang sama dua kali.
- `pending` selalu menahan kursi. Kursinya baru lepas setelah `expireStale()` mengubahnya menjadi `expired`. Tidak ada cron: metode itu dipanggil sebelum denah, checkout, riwayat, dan daftar booking di panel dibaca.
- Pembeli punya 15 menit untuk membayar (dikirim ke Midtrans), lalu kursinya ditahan 5 menit lagi untuk notifikasi yang terlambat.
- Satu transaksi maksimal 10 kursi, dan satu akun maksimal menahan 20 kursi yang belum dibayar.

**Jadwal bentrok** ditolak oleh formulir jadwal di panel lewat `Showtime::overlapping()`. `Showtime::create()` langsung tidak memeriksanya. Pakai `whereTime`, karena SQLite menyimpan jam kiriman formulir tanpa detik.

**Jadwal yang dibatalkan tetap ada di `showtimes`** dengan `canceled_at` terisi. Kueri baru untuk penonton, agen, atau angka operasional harus memakai `Showtime::active()`; `Movie::showtimes()` sudah menyaringnya. Pesanannya menjadi `canceled`, poin dan kuota promonya dikembalikan, sedangkan uangnya dikembalikan manual. Jadwal yang sudah punya pesanan tidak bisa dihapus lewat model.

**Hapus data di basis data berantai sampai ke pesanan.** Model yang menyimpan riwayat penjualan (film, studio, jadwal, produk, kategorinya, akun, pesanan, tiket, snack) memakai `app/Models/Concerns/GuardsDeletion.php`: `delete()` mengembalikan `false` dan `deletionProblem()` memberi alasannya, yang tampil di panel. `Model::where(...)->delete()` melewatinya. Model baru yang dirujuk pesanan harus ikut memakainya.

**Artikel terjadwal** disimpan sebagai `archived`, lalu terbit saat pertama kali dibaca setelah waktunya (`app/Models/Post.php:28-68`). Tidak ada cron.

**Zona waktu.** Jam tayang ditulis dan ditampilkan sebagai WIB. Bawaannya `Asia/Jakarta`; `.env` lama yang masih berisi `APP_TIMEZONE=UTC` menggeser batas waktu booking dan promo 7 jam.

**`env()` hanya di `config/`.** Di tempat lain nilainya `null` setelah `config:cache`. Pakai `config()`; `ProductionConfigTest` menolak `env()` di `app/`.

**Jangan jalankan `composer update` tanpa nama paket.** Itu ikut menaikkan paket turunan ke versi utama baru, misalnya Symfony 8. Sebutkan paketnya dan periksa perubahan `composer.lock`. Setelah Filament naik versi, commit juga aset di `public/css`, `public/js`, dan `public/fonts`, karena server tidak membuatnya sendiri.

**Pemberitahuan Filament disimpan di cache**, bukan di sesi. Test yang membaca isinya memakai komponen `Notifications`; contohnya di `DeletionGuardTest`.

**Isi artikel adalah HTML mentah.** `PostController::show()` menyaringnya dengan `Str::sanitizeHtml()` saat ditampilkan; yang tersimpan di basis data belum tersaring. Tempat baru yang menampilkannya sebagai HTML harus menyaringnya juga.

**Nama lama yang sengaja tersisa.** `movieflix:demo-daily` tetap dikenali sebagai alias karena cron server mungkin masih memakainya. Folder di laptop dan server, container, dan basis data lokal juga tetap bernama `movieflix`. Booking lama berawalan `MVX-`, yang baru `CNP-`. `movieflix.digitify.my.id` dialihkan ke `cinaptic.digitify.my.id` lewat `public/.htaccess`; keduanya memakai folder yang sama.

**Lainnya**
- CSS panel `/admin` tidak memuat kelas Tailwind bebas seperti `flex` atau `text-sm`. Pakai komponen `x-filament::` atau tulis gayanya di Blade.
- Panel hanya memeriksa peran admin saat halaman dibuka. Halaman yang punya aksi harus memeriksanya lagi di `hydrate()`; lihat `Assistant` dan `ScanTicket`.
- Angka omzet dan tiket terjual memakai `Booking::paid()`, menurut `created_at`; tidak ada kolom `paid_at` di `bookings`.
- Akun yang belum terverifikasi boleh masuk, karena tautan verifikasi dan kirim ulang butuh login. Jangan menolaknya di `LoginRequest`.
- Email dari Facebook tidak dianggap terverifikasi, jadi tidak pernah dipakai untuk menautkan akun.
- Flash `error` tidak dibagikan ke React; hanya `message`.
- Pembatas permintaan ada di `AppServiceProvider` dan memakai nama (`throttle:checkout`). Bentuk `throttle:30,1` memakai satu hitungan bersama untuk semua rute milik akun itu.
- Pustaka pemindai QR disimpan di `public/js/` dengan versi di nama berkasnya. Jangan memuat skrip dari CDN.
- `PostSeeder` dan `PostFactory` memakai judul film komersial. Jangan dipakai untuk demo.
- Situs berjalan di *shared hosting* tanpa Composer dan Node, dan fungsi PHP `symlink` serta `exec` dimatikan. `storage:link` gagal di sana; pakai `ln -s`. Jangan membuat kode yang bergantung pada fungsi itu.
- Yang lewat antrean hanya job `RunAgent` (270 detik) dan email di `app/Mail/`. E-tiket sengaja tidak dikirim dari event model `Booking`, karena penjualan demo juga lunas lewat model; di produksi alamat berakhiran `.test` dilewati. QR-nya memakai `chillerlan/php-qrcode` bawaan Filament dan ekstensi `gd`; tanpa `gd`, email hanya memuat kode booking. Jadwal Laravel (`schedule:run`) belum dipakai; `cinaptic:demo-daily` dipanggil langsung oleh cron server. `retry_after` antrean harus tetap lebih lama dari batas waktu job (`RunAgentTest`). Tanpa worker, run tetap `queued` lalu ditandai gagal setelah 6 menit saat halaman Asisten dibuka.
- `DemoSeeder` mengisi 28 hari ke belakang sampai 14 hari ke depan, dihitung dari hari dijalankan. `cinaptic:demo-daily` melanjutkannya dan menolak basis data tanpa pelanggan, film, dan studio demo. Pembeli fiktifnya sengaja tidak memakai promo dan tidak bertambah karena promo, supaya halaman Asisten tidak menampilkan dampak karangan. Target kursinya harus tetap bila dihitung ulang dan tidak boleh turun saat hari tayang mendekat; selain itu penjualannya bertambah setiap kali dijalankan.

## Aturan kerja

1. **Jangan tulis password, API key, atau isi `.env`** di berkas mana pun, termasuk dokumentasi dan test.
2. **Rincian celah keamanan hanya di `docs/private/`.** Di commit, PR, dan berkas publik cukup tulis ID, misalnya "S-01".
3. **Jangan jalankan `cinaptic:reset-demo`, `migrate:fresh`, atau `db:wipe`** sebelum memastikan nama basis datanya dan mendapat izin. Semuanya menghapus data.
4. Pakai basis data lokal saja. Jangan menyentuh server produksi tanpa diminta.
5. Data demo, tangkapan layar, dan video harus fiktif. Jangan kirim data pelanggan ke LLM.
6. Satu butir di `docs/PLAN.md` = satu commit. Commit dan push hanya bila diminta.
7. Bila dokumen berbeda dengan kode, ikuti kode dan laporkan bedanya.
8. Jangan mengarang. Yang tidak bisa dipastikan ditulis "PERLU KONFIRMASI".

**Aturan khusus agen**
- LLM tidak pernah menulis ke `promos`, `posts`, `bookings`, `showtimes`, atau `products`. Hanya `ProposalExecutor` yang melakukannya, setelah admin menyetujui.
- Jangan membuat tool untuk mengubah harga, menandai lunas, menghapus data, atau mengirim pesan.
- Semua panggilan LLM lewat `LlmClient`; test memakai `Tests\Support\FakeLlmClient`. Permintaan `Http` yang tidak dipalsukan menggagalkan test (`tests/Pest.php`).

- Perilaku *prompt*, termasuk nama tool dan kolomnya, harus dicoba ke LLM sungguhan. `FakeLlmClient` hanya membuktikan alur kodenya, bukan apa yang dipilih model.

**Batas lomba:** karya dikumpulkan 6 Januari 2027 pukul 23.59 WIB. Setelah itu kode tidak boleh diubah, dan situs harus hidup minimal sampai 19 Januari 2027 pukul 23.59 WIB.
