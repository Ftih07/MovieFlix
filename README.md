# MovieFlix

Aplikasi web pemesanan tiket untuk bioskop kecil dan independen: jadwal, kursi, makanan dan minuman, promo, poin, pembayaran, tiket QR, dan panel admin.

Proyek ini sedang dikembangkan untuk **GDGoC IPB Tech League 2026, cabang Software Development**, dengan tambahan agen AI operasional yang selalu menunggu persetujuan admin.

- Aplikasi: PERLU KONFIRMASI (tautan *deployment* final)
- Video demonstrasi: PERLU KONFIRMASI
- Tim: PERLU KONFIRMASI (nama tim dan anggota)

> **Status 25 Desember 2026:** aplikasi tiket sudah berjalan. Agen AI baru punya kode dasar dan **belum bisa dipakai**. Lihat [docs/AGENT.md](docs/AGENT.md) dan [docs/PLAN.md](docs/PLAN.md).

## Fitur utama

**Penonton**
- Cari film, lihat jadwal, dan pilih kursi dari denah studio
- Tambah makanan dan minuman, pakai kode promo, atau tukar poin
- Bayar lewat Midtrans Snap (mode *sandbox*) dan terima tiket QR
- Baca artikel, beri komentar, suka, dan simpan

**Admin** (`/admin`)
- Kelola film, studio, jadwal, produk, promo, artikel, dan komentar
- Lihat omzet, tiket, dan booking terbaru
- Pindai tiket QR dan serahkan pesanan makanan

**Agen AI (belum dibangun)**
- Menerima instruksi seperti "isi jadwal sepi minggu depan, diskon maksimal 30%"
- Memecah tugas dan membaca okupansi, penjualan, makanan terlaris, serta promo lewat *tool calling*
- Menyusun usulan promo dan draf artikel; tidak ada yang aktif sebelum admin menyetujui

### Fitur lama dan fitur baru

| Bagian | Asal |
|---|---|
| Katalog, booking, makanan, promo, poin, pembayaran, artikel, login, panel admin, pindai tiket | Proyek lama, 18-26 Maret 2026 |
| Seeder data demo sintetis dan perintah akun demo | Baru, 11 Desember 2026 |
| Agen AI, gerbang persetujuan, log agen, dan promo bertarget jadwal | Baru, direncanakan 25 Desember 2026 - 6 Januari 2027 |

## Teknologi

| Bagian | Versi |
|---|---|
| PHP | 8.2 ke atas (CI memakai 8.4) |
| Laravel | 12.55 |
| Filament / Livewire | 5.4 / 4.2 |
| Inertia (Laravel / React) | 2.0 / 2.0 |
| React / TypeScript | 19.0 / 5.7 |
| Tailwind CSS / Vite | 4.0 / 6.1 |
| Pest | 3.8 |
| Basis data | SQLite untuk bawaan lokal dan test; MySQL 8 juga didukung |

## Prasyarat

- PHP 8.2+ dengan ekstensi yang dibutuhkan Laravel, `intl`, dan `pdo_sqlite` atau `pdo_mysql`
- Composer 2
- Node.js 22 dan npm
- Akun Midtrans *sandbox*, hanya bila ingin mencoba pembayaran

## Variabel lingkungan

Salin `.env.example` menjadi `.env`. Jangan pernah meng-*commit* `.env`.

| Variabel | Wajib | Keterangan |
|---|---|---|
| `APP_KEY` | Ya | Dibuat oleh `php artisan key:generate` |
| `APP_URL` | Ya | Untuk lokal: `http://localhost:8000` |
| `APP_TIMEZONE` | Ya | `Asia/Jakarta` (bawaan). Jam tayang ditulis sebagai WIB, jadi jangan diganti ke `UTC` |
| `DB_CONNECTION` | Ya | `sqlite` (bawaan) atau `mysql` beserta `DB_*` lainnya |
| `MAIL_MAILER` | Ya | `log` untuk lokal; email verifikasi ditulis ke `storage/logs/laravel.log` |
| `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY` | Untuk pembayaran | Kunci *sandbox* |
| `MIDTRANS_IS_PRODUCTION` | Untuk pembayaran | `false` untuk *sandbox*. Alamat API dan Snap.js mengikuti nilai ini |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Tidak | Login Google; tombolnya muncul bila keduanya terisi. `GOOGLE_REDIRECT_URI` hanya bila alamatnya bukan `/auth/google/callback` |
| `FACEBOOK_CLIENT_ID`, `FACEBOOK_CLIENT_SECRET` | Tidak | Login Facebook; tombolnya muncul bila keduanya terisi. `FACEBOOK_REDIRECT_URI` hanya bila alamatnya bukan `/auth/facebook/callback` |

Di server produksi, ubah juga nilai yang tertulis di bagian atas `.env.example` (`APP_ENV`, `APP_DEBUG`, `APP_URL`, `LOG_*`, `SESSION_SECURE_COOKIE`), lalu jalankan `php artisan config:cache`.

Variabel `LLM_*` dan `AGENT_*` disiapkan untuk agen AI dan belum dipakai halaman mana pun. Penjelasannya ada di [docs/AGENT.md](docs/AGENT.md#61-konfigurasi).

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

## Contoh pemakaian

1. Masuk sebagai penonton di `/login`.
2. Buka **Movies**, pilih film, lalu tekan **Pilih Kursi** pada salah satu jadwal.
3. Pilih kursi, tambah makanan, dan masukkan kode `HEMAT20` (belanja minimal Rp100.000).
4. Tekan **Checkout & Bayar**. Langkah ini membutuhkan kunci Midtrans *sandbox*.
5. Buka **History** untuk melihat tiket QR. Akun `penonton1` sudah punya contoh booking lunas.
6. Masuk sebagai admin di `/admin/login`, lalu buka **Scan Ticket** untuk memindai tiket.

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

Password untuk juri: PERLU KONFIRMASI (jalur penyampaian ke panitia).

## Lisensi dan penghargaan

Lisensi: PERLU KONFIRMASI. Berkas `LICENSE` belum ada.

- Dibangun di atas [Laravel React Starter Kit](https://github.com/laravel/react-starter-kit) (MIT)
- Laravel, Filament, Livewire, Inertia, React, Tailwind CSS, Radix UI, Lucide, dan pustaka lain di `composer.json` serta `package.json`
- Pembayaran: Midtrans. Sebagian gambar latar: Unsplash
- Film, orang, produk, dan artikel dari `DemoSeeder` seluruhnya fiktif
- Alat bantu AI: Claude Code, dipakai untuk audit dan dokumentasi. Pemakaian lain: PERLU KONFIRMASI
