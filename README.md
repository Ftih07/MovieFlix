# MovieFlix

Aplikasi web pemesanan tiket untuk bioskop kecil dan independen: jadwal, kursi, makanan dan minuman, promo, poin, pembayaran, tiket QR, dan panel admin.

Proyek ini dikembangkan untuk **GDGoC IPB Tech League 2026, cabang Software Development**, dengan tambahan agen AI operasional yang selalu menunggu persetujuan admin.

- Aplikasi: <https://movieflix.digitify.my.id> (data fiktif, pembayaran *sandbox*)
- Video demonstrasi: PERLU KONFIRMASI
- Tim: Pecut Pecut AI
- Anggota: Naufal Fathi Rizqy Fadhilah (ketua), Audrey Vicasia Simamora, Nam Ye Jin, Rizki Alfarizi
- Lisensi: [MIT](LICENSE)

> **Status 26 Desember 2026:** aplikasi tiket dan agen AI sudah berjalan di server. Di sana agennya memakai `gemini-3.5-flash-lite`; di lokal diuji dengan `qwen3:8b` lewat Ollama. Lihat [docs/AGENT.md](docs/AGENT.md) dan [docs/PLAN.md](docs/PLAN.md).

## Fitur utama

**Penonton**
- Cari film, saring jadwal menurut tipe dan nama studio, lihat sisa kursinya, dan pilih kursi dari denah studio
- Tambah makanan dan minuman, pakai kode promo, atau tukar poin
- Bayar lewat Midtrans Snap (mode *sandbox*) dan terima tiket QR di situs dan lewat email
- Baca artikel, beri komentar, suka, dan simpan

**Admin** (`/admin`)
- Buat template denah kursi, lalu pakai di beberapa studio
- Kelola film, studio, jadwal, produk, promo, artikel, dan komentar
- Lihat omzet, tiket, dan booking terbaru
- Pindai tiket QR dan serahkan pesanan makanan

**Agen AI** (menu **Asisten** di `/admin`)
- Menerima instruksi seperti "isi jadwal sepi minggu depan, diskon maksimal 30%"
- Menyusun rencana, lalu membaca okupansi jadwal, promo aktif, dan makanan terlaris lewat *tool calling*
- Menyusun usulan promo untuk jadwal sepi. Promo baru dibuat setelah admin menekan **Setujui**, dan server memeriksa ulang datanya saat itu
- Usulan bisa dikurangi dulu lewat **Ubah**: diskon, kuota, atau jadwalnya. Usulan asli dari AI tetap tersimpan
- Jadwal sepi, besar diskon, dan kuota dihitung server, bukan AI
- Menampilkan setiap langkah, jadwal sepi yang belum diusulkan, dan laporan tanpa AI bila AI-nya gagal
- Menampilkan penjualan jadwal promo dibanding rata-rata 28 harinya setelah filmnya tayang. Di data demo, angkanya ditandai simulasi
- Menyimpan setiap instruksi, langkah, usulan, dan keputusan di **Riwayat Asisten**, yang hanya bisa dibaca

### Fitur lama dan fitur baru

| Bagian | Asal |
|---|---|
| Katalog, booking, makanan, promo, poin, pembayaran, artikel, login, panel admin, pindai tiket | Proyek lama, 18-26 Maret 2026 |
| Seeder data demo sintetis dan perintah akun demo | Baru, 11 Desember 2026 |
| Agen AI, gerbang persetujuan, log agen, dan promo bertarget jadwal | Baru, dikerjakan sejak 25 Desember 2026 |
| Perbaikan pada checkout, pesanan makanan, login Google dan Facebook, foto profil, dan dasbor | Perbaikan fitur lama, 25 Desember 2026 |

## Teknologi

| Bagian | Versi |
|---|---|
| PHP | 8.2 sampai 8.4 (CI memakai 8.4) |
| Laravel | 12.55 |
| Filament / Livewire | 5.4 / 4.2 |
| Inertia (Laravel / React) | 2.0 / 2.0 |
| React / TypeScript | 19.0 / 5.7 |
| Tailwind CSS / Vite | 4.0 / 6.1 |
| Pest | 3.8 |
| Basis data | SQLite untuk bawaan lokal dan test; MySQL 8 juga didukung |

## Prasyarat

- PHP 8.2 sampai 8.4 (PHP 8.5 ditolak salah satu pustaka) dengan ekstensi yang dibutuhkan Laravel, `intl`, `gd` (QR di email), dan `pdo_sqlite` atau `pdo_mysql`
- Composer 2
- Node.js 22 dan npm
- Akun Midtrans *sandbox*, hanya bila ingin mencoba pembayaran
- [Ollama](https://ollama.com) dengan model `qwen3:8b`, hanya bila ingin mencoba agen AI

## Variabel lingkungan

Salin `.env.example` menjadi `.env`. Jangan pernah meng-*commit* `.env`.

| Variabel | Wajib | Keterangan |
|---|---|---|
| `APP_KEY` | Ya | Dibuat oleh `php artisan key:generate` |
| `APP_URL` | Ya | Untuk lokal: `http://localhost:8000` |
| `APP_TIMEZONE` | Ya | `Asia/Jakarta` (bawaan). Jam tayang ditulis sebagai WIB, jadi jangan diganti ke `UTC` |
| `DB_CONNECTION` | Ya | `sqlite` (bawaan) atau `mysql` beserta `DB_*` lainnya |
| `MAIL_MAILER` | Ya | `log` untuk lokal; email verifikasi dan e-tiket ditulis ke `storage/logs/laravel.log` |
| `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY` | Untuk pembayaran | Kunci *sandbox* |
| `MIDTRANS_IS_PRODUCTION` | Untuk pembayaran | `false` untuk *sandbox*. Alamat API dan Snap.js mengikuti nilai ini |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Tidak | Login Google; tombolnya muncul bila keduanya terisi. `GOOGLE_REDIRECT_URI` hanya bila alamatnya bukan `/auth/google/callback` |
| `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET` | Tidak | Login Facebook; tombolnya muncul bila keduanya terisi. `FACEBOOK_REDIRECT_URI` hanya bila alamatnya bukan `/auth/facebook/callback` |
| `LLM_BASE_URL`, `LLM_MODEL` | Untuk agen AI | Alamat dan model LLM dengan API yang kompatibel dengan OpenAI. Untuk Ollama di komputer yang sama: `http://localhost:11434/v1` dan `qwen3:8b` |
| `LLM_API_KEY` | Untuk agen AI | Kosongkan untuk Ollama; isi bila penyedianya memakai kunci |

Di server produksi, ubah juga nilai yang tertulis di bagian atas `.env.example` (`APP_ENV`, `APP_DEBUG`, `APP_URL`, `LOG_*`, `SESSION_SECURE_COOKIE`), lalu jalankan `php artisan config:cache`.

Variabel `LLM_*` lainnya dan `AGENT_*`, seperti batas diskon dan batas pemakaian, sudah punya nilai bawaan. Penjelasannya ada di [docs/AGENT.md](docs/AGENT.md#61-konfigurasi).

## Cara menjalankan

```bash
git clone https://github.com/Ftih07/MovieFlix.git
cd MovieFlix
composer install
npm install

cp .env.example .env
php artisan key:generate
```

Siapkan basis data dan data demo:

```bash
touch database/database.sqlite
php artisan migrate
php artisan storage:link
php artisan movieflix:reset-demo
```

> **Perhatian:** `movieflix:reset-demo` **menghapus seluruh isi basis data**, lalu mengisinya dengan data fiktif. Perintah ini meminta Anda mengetik nama basis data dan menolak berjalan di *production*. Jangan jalankan pada basis data yang masih dibutuhkan.

Jalankan server, antrean, dan Vite sekaligus:

```bash
composer dev
```

Buka <http://localhost:8000>, dan panel admin di <http://localhost:8000/admin/login>.

### Test dan build

```bash
php artisan config:clear
php artisan test
npm run build
```

Test memakai SQLite di memori, jadi tidak menyentuh basis data Anda selama konfigurasi tidak di-*cache*. Karena itu `config:clear` dijalankan lebih dulu.

### Memperbarui situs

Setiap *push* ke `main` yang lulus test dirakit GitHub Actions menjadi branch `deploy`, lengkap dengan `vendor` dan hasil *build*. Server tidak memerlukan Composer dan Node; dari folder aplikasinya cukup jalankan:

```bash
bash deploy.sh
```

`.env`, basis data, dan berkas unggahan tidak tersentuh.

## Contoh pemakaian

1. Masuk sebagai penonton di `/login`.
2. Buka **Movies**, pilih film, lalu tekan **Pilih Kursi** pada salah satu jadwal.
3. Pilih kursi, tambah makanan, dan masukkan kode `HEMAT20` (belanja minimal Rp100.000).
4. Tekan **Checkout & Bayar**. Langkah ini membutuhkan kunci Midtrans *sandbox*.
5. Buka **History** untuk melihat tiket QR. Akun `penonton1` sudah punya contoh booking lunas.
6. Masuk sebagai admin di `/admin/login`, lalu buka **Scan Ticket** untuk memindai tiket.

Mencoba agen AI (membutuhkan `LLM_BASE_URL` dan antrean yang berjalan; `composer dev` sudah menjalankan antreannya):

1. Masuk sebagai admin, lalu buka **Asisten**.
2. Tulis `Isi jadwal sepi minggu depan, diskon maksimal 30%.`, pilih periode jadwalnya, lalu tekan **Jalankan asisten**.
3. Lihat rencana dan langkahnya, lalu periksa angka di kartu usulan.
4. Tekan **Setujui**, **Ubah**, atau **Tolak**. Bila disetujui, diskonnya hanya berlaku di jadwal yang tercantum.

### Menjaga data demo tetap baru

`DemoSeeder` mengisi jadwal sampai 14 hari ke depan. Supaya situs demo tidak kehabisan jadwal, jalankan perintah ini sekali sehari, misalnya lewat cron:

```bash
php artisan movieflix:demo-daily
```

Perintah ini menambah jadwal dan penjualan fiktif tanpa menghapus data, dan mengejar hari yang terlewat. Basis data yang tidak berisi data demo ditolak.

## Akun demo

| Peran | Email | Halaman masuk |
|---|---|---|
| Admin | `admin@movieflix.test` | `/admin/login` |
| Penonton | `penonton1@movieflix.test` | `/login` |
| Penonton | `penonton2@movieflix.test` | `/login` |

Password sengaja tidak ditulis di repositori publik ini. Di komputer sendiri, password acak tampil **satu kali** di terminal setelah `movieflix:reset-demo`. Untuk mengganti password akun demo tanpa mengubah data lain:

```bash
php artisan movieflix:demo-accounts
```

Password untuk juri ditulis di proposal yang dikirim ke panitia.

## Lisensi dan penghargaan

Kode MovieFlix memakai lisensi [MIT](LICENSE). Proyek ini dibangun di atas [Laravel React Starter Kit](https://github.com/laravel/react-starter-kit) (MIT).

**Pustaka utama**

| Pustaka | Lisensi |
|---|---|
| Laravel, Socialite, Filament, Livewire, Inertia, Ziggy | MIT |
| `midtrans/midtrans-php` | MIT |
| `chillerlan/php-qrcode` | MIT dan Apache-2.0 |
| React, Tailwind CSS, Vite, Radix UI, Headless UI, react-hot-toast, react-qr-code, html-to-image | MIT |
| Lucide | ISC |
| TypeScript, class-variance-authority, [html5-qrcode](https://github.com/mebjas/html5-qrcode) 2.3.9 (disimpan di `public/js/`) | Apache-2.0 |
| Pest, Pint, ESLint, Prettier | MIT |

Daftar lengkap beserta versinya ada di `composer.lock` dan `package-lock.json`.

**Aset dan layanan**

| Aset | Sumber | Lisensi |
|---|---|---|
| Foto latar | [Unsplash](https://unsplash.com) | [Unsplash License](https://unsplash.com/license) |
| Font Instrument Sans | [Bunny Fonts](https://fonts.bunny.net/family/instrument-sans) | OFL-1.1 |
| Suara saat memindai tiket | [Mixkit](https://mixkit.co/free-sound-effects/) | [Mixkit License](https://mixkit.co/license/) |
| Gambar pengganti | placehold.co | Dibuat otomatis oleh layanannya |
| Logo | Sementara; akan diganti logo buatan tim | - |
| Film, poster, orang, produk, dan artikel demo | Dibuat oleh `DemoSeeder`, seluruhnya fiktif | MIT |

Pembayaran memakai Midtrans *sandbox*. Model AI: Gemini (Google) di server dan Qwen3 lewat Ollama di lokal.

### Deklarasi alat bantu AI

- **Claude Code (Anthropic)** dipakai untuk audit, perancangan, dokumentasi, serta menulis sebagian besar kode dan test yang ditambahkan sejak 25 Desember 2026, termasuk agen AI. Alat ini juga membantu perintah akun demo pada 11 Desember 2026.
- **Claude (claude.ai)** dipakai untuk *brainstorming* ide, menyusun *prompt*, dan meninjau rencana serta dokumen.
- Tim menentukan prioritas, mencoba hasilnya di browser, dan menyetujui setiap perubahan sebelum di-*commit*.
- Commit yang dibantu memuat baris `Co-Authored-By: Claude`.
