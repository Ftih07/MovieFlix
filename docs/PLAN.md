# Rencana kerja 25 Desember 2026 - 6 Januari 2027

Target: karya terkirim **6 Januari 2027 pukul 12.00 WIB**, hampir 12 jam sebelum batas resmi 23.59 WIB.

## Tim dan aturan

- **Satu developer (fullstack)** mengerjakan seluruh kode, kecuali butir 42. Anggota UI/UX mengerjakan butir 42 dan poster. **Anggota 3 dan 4** mengerjakan proposal dan video.
- Tim sudah terdaftar.
- Satu butir bernomor = satu commit. Centang butirnya di commit yang sama.
- Setiap commit: `php artisan config:clear`, test lulus, `npm run build` berhasil, dan perubahannya dibaca ulang sendiri.
- "Internal S-xx/B-xx" merujuk ke dokumen privat tim. **Jangan menulis rinciannya di commit, PR, proposal, atau berkas publik.**
- Jam adalah perkiraan untuk satu developer, sudah termasuk test dan pemeriksaan manual. Belum pernah dibandingkan dengan kecepatan nyata; koreksi setelah butir 2-6 selesai.

## Ringkasan jam

| Kelompok | Jam |
|---|---|
| Wajib, butir bernomor 1-35, 40, 41, dan 43 | 87,5 |
| Wajib, tanpa commit: uji *hosting*, *deploy*, uji penerimaan, berkas lomba | 16,5 |
| **Total wajib** | **104** |
| Kalau masih ada waktu, butir 38-39 | 5 |
| **Total semuanya** | **109** |

Butir 1-31, 40, 41, dan 43, uji *hosting*, dan *deploy* pertama selesai pada 25 Desember. Butir 32, 38, 39, 44-56, serta uji penerimaan selesai pada 26 Desember. Sisanya **11 jam wajib**, dibagi per hari:

| | 25 Des | 26 | 27 | 28 | 29 | 30 | 31 | 1 Jan | 2 | 3 | 4 | 5 | 6 |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Wajib | - | - | - | - | - | - | - | - | 2 | 4,5 | 0,5 | 2 | 2 |

- Butir 40-43 ditambahkan pada 25 Desember, setelah butir 1-28 selesai lebih cepat dari jadwal. Butir 42 dikerjakan anggota UI/UX, jadi jamnya tidak masuk total. Nomor 36 dan 37 dilepas dan tidak dipakai lagi.
- Sisa waktu setiap hari untuk perkiraan yang meleset, perbaikan, dan istirahat; jangan diisi fitur lain.
- Bila sehari tertinggal, kejar dengan sisa waktu hari itu atau 3-4 Januari. Bila M2 atau M3 mundur lebih dari 1 hari, pakai bagian "Bila terlambat".

## Tonggak

| Tanggal | Syarat lulus | Bila gagal |
|---|---|---|
| **M1**, Sab 26 Des pukul 18.00. **Tercapai 25 Des** | *Hosting* diputuskan: *shared hosting* atau VPS | Pilih VPS |
| **M2**, Sel 29 Des | Dengan LLM palsu: instruksi, usulan, setujui, promo tercipta, dan harga checkout berubah. Semuanya dibuktikan test | Kerjakan M2 dulu; halaman Asisten mundur |
| **M3**, Rab 30 Des | Alur yang sama lewat halaman Asisten dengan `qwen3:8b` | Lepaskan semua butir "Kalau masih ada waktu" |
| **M4**, Kam 31 Des. **Tercapai 25 Des** | Berjalan di server dengan Gemini dan data fiktif | Lihat "Kapan pindah ke VPS" |
| **M5**, Sen 4 Jan pukul 23.59 | Uji ulang selesai di server. **Kode dibekukan**; fitur baru sudah ditutup 2 Januari malam | Hanya perbaikan yang menghalangi demo |

## Wajib

### Jumat 25 Desember

- [x] Tanpa commit (0,5 jam): Internal S-25
- [x] 1. (0,5 jam) Tambah dokumentasi proyek dan abaikan `docs/private/`
- [x] 2. (2,5 jam) Internal S-02
- [x] 3. (4 jam) Internal S-01 dan B-05
- [x] 4. (1 jam) Internal S-03
- [x] 5. (1 jam) Internal S-04
- [x] 6. (2 jam) Rapikan konfigurasi produksi dan `.env.example` (Internal S-10, S-11, S-12, B-08)
- [x] Tanpa commit (0,5 jam): siapkan akses *hosting*, subdomain uji, dan kunci API Gemini untuk besok

### Sabtu 26 Desember (M1)

- [x] Tanpa commit (4 jam): uji *shared hosting*; selesai 25 Desember, hasilnya di "Uji *shared hosting*"
- [x] 7. (3 jam) Internal S-06, termasuk pemeriksaan di MySQL dengan basis data uji terpisah
- [x] 8. (1 jam) Perbaiki login Google dan Facebook, dan aktifkan hanya bila kuncinya terisi, beserta test (Internal S-13)
- [x] 9. (1 jam) Hitung hanya booking lunas di widget dasbor beserta test (Internal B-01)
- [x] 10. (1,5 jam) Tambah `config/agent.php`, `LlmClient`, `LlmResponse`, dan `FakeLlmClient`
- [x] 11. (1,5 jam) Tambah migrasi dan model `agent_runs`, `agent_steps`, dan `agent_proposals`
- [x] 29. (3 jam) Tambah perintah harian yang mengisi jadwal dan penjualan demo fiktif tanpa menghapus data (Internal B-19)
- [x] 30. (2 jam) Tambah test *end-to-end*: instruksi, usulan, setujui, dan harga checkout
- [x] 44. (tambahan) Rakit versi siap pakai di GitHub Actions dan perbarui server lewat `deploy.sh`, menggantikan ZIP

### Minggu 27 Desember

- [x] 12. (2,5 jam) Tambah `OpenAiCompatibleClient` dengan `reasoning_effort` dan pengiriman balik pesan asisten secara utuh, beserta test `Http::fake`
- [x] 13. (2 jam) Perluas `DemoSeeder` ke 28 hari ke belakang dan 14 hari ke depan
- [x] 14. (3,5 jam) Tambah `PeriodResolver` dan `OccupancyService`: tanggal pasti, *baseline*, `needs_promo`, dan kelompok diskon dari config, beserta test
- [x] 15. (2,5 jam) Tambah `ToolRegistry` dengan `set_plan` dan `get_showtime_occupancy`
- [x] 16. (1,5 jam) Tambah tool `get_active_promos` dan `get_top_snacks`
- [x] 40. (4 jam) Agen mengikuti batasan film, studio, atau jenis hari di instruksi; server tetap memeriksa isinya, beserta test dan percobaan di `qwen3:8b`
- [x] 45. (tambahan) Ganti nama proyek di kode, dokumen, GitHub, dan server; daftar periksanya di "Ganti nama proyek". Dikerjakan sebelum butir 42, supaya anggota UI/UX langsung memakai nama baru

### Senin 28 Desember

- [x] 17. (4 jam) Tambah `AgentRunner`: loop, pencatatan langkah, urutan wajib, serta batas putaran dan waktu
- [x] 18. (2 jam) Tambah job `RunAgent` dengan batas waktu dan `retry_after` yang sesuai
- [x] 19. (3 jam) Tambah target jadwal pada promo: migrasi, relasi, `PromoService`, pengecualian di `OccupancyService` untuk jadwal yang sudah menjadi target promo aktif, dan target di hasil `get_active_promos` (Internal B-02)
- [x] 20. (2,5 jam) Kirim jadwal ke perhitungan promo di pratinjau dan checkout; saring promo di pilihan kode
- [x] 41. (4 jam) Internal S-07 dan S-08

### Selasa 29 Desember (M2)

- [x] 21. (2,5 jam) Tambah tool `propose_promo` dengan jadwal, diskon, kuota, dan masa berlaku dari server
- [x] 22. (4 jam) Tambah `ProposalExecutor` dengan validasi ulang beserta test klik ganda dan kedaluwarsa
- [x] 23. (1 jam) Tambah test privasi dan test larangan tool
- [x] 24. (4 jam) Tambah halaman Asisten: formulir, rencana, dan langkah berjalan

### Rabu 30 Desember (M3)

- [x] 25. (2,5 jam) Tambah kartu usulan dengan tombol Setujui dan Tolak
- [x] 26. (1 jam) Tampilkan jadwal `needs_promo` yang belum diusulkan di ringkasan
- [x] 27. (1,5 jam) Tambah laporan cadangan tanpa AI dan penanganan LLM gagal
- [x] 28. (1,5 jam) Tambah pembatasan run, batas token harian, dan penanda run macet
- [x] 43. (4 jam) Tampilkan hasil promo agen: tiket terjual dan okupansi jadwal target dibanding rata-rata 28 hari; di data demo ditandai "simulasi"

### Kamis 31 Desember (M4)

- [x] Tanpa commit (3 jam): *deploy* ke *hosting* terpilih dengan basis data baru berisi data fiktif, `APP_DEBUG=false`, dan `APP_TIMEZONE=Asia/Jakarta`; pasang cron atau worker, serta cron harian untuk `php artisan movieflix:demo-daily`; ganti password akun demo
- [x] 31. (2,5 jam) Setel *prompt* dengan 10 instruksi uji tetap pada `qwen3:8b` dan Gemini; catat hasilnya di `docs/`. Di Gemini 3 instruksi di laptop dan 5 di server
- [x] Tanpa commit (2 jam): uji penerimaan di server, termasuk pembayaran sandbox dan tampilan ponsel

### Jumat 1 Januari

- [x] 32. (3 jam) Perbaiki temuan uji penerimaan: halaman Scan Ticket (Internal B-11 dan B-12) dan rencana AI yang tertimpa. Temuan tampilan masuk butir 42
- [x] 46. (tambahan) Perbaiki poin, kuota promo, diskon, batas permintaan, komentar, skrip luar, dan tanggal filter film (Internal S-15 sampai S-19, S-26, B-07, dan B-22)
- [x] 47. (tambahan) Perbaiki verifikasi email yang terlambat atau dibuka di browser lain (Internal B-23)
- [x] 48. (tambahan) Kirim e-tiket QR lewat email setelah booking lunas, tolak jadwal yang bentrok di studio yang sama (Internal B-09), dan kabari pembeli bila jadwalnya diubah atau dibatalkan
- [x] 49. (tambahan) Tambah tipe studio, saringan jadwal menurut tipe dan studio, serta sisa kursi per jadwal
- [x] 50. (tambahan) Tambah template denah kursi buatan admin, dan perbaiki kursi yang terpotong di ponsel
- [x] 51. (tambahan) Asisten mengenali tipe studio di instruksi, misalnya "studio Premiere"; dicoba di `qwen3:8b`
- [x] 52. (tambahan) Cegah penghapusan data yang ikut menghapus riwayat penjualan, dan sisakan pesanannya saat pembeli menghapus akun (Internal S-21)
- [x] 53. (tambahan) Hanguskan poin yang kedaluwarsa, hapus halaman buat pesanan di panel, serta perbaiki tautan film, label artikel terjadwal, dan nama penulis (Internal B-04, B-10, B-13, B-15, B-20)
- [x] 54. (tambahan) Perbarui paket yang punya celah keamanan dan kunci versinya (Internal S-09 dan B-18)
- [x] 55. (tambahan) Saring isi artikel saat ditampilkan, paksa cookie sesi lewat HTTPS di produksi, dan batasi izin GitHub Actions (Internal S-05, S-24, dan izin di S-22)
- [x] 56. (tambahan) Tambah halaman Kebijakan Privasi di `/privacy`. Google baru membuka tombol *Publish app* bila tautannya diisi

### Sabtu 2 Januari

- [ ] 42. (dikerjakan anggota UI/UX, paling lambat malam ini) Rapikan tampilan: denah kursi di ponsel, satu bahasa, nama panel, footer, dan gambar (Internal B-06, B-14, B-16, B-21)
- [ ] 33. (2 jam) Periksa dan gabungkan butir 42, lalu terapkan masukan untuk halaman Asisten
- **Fitur baru ditutup malam ini**

### Minggu 3 Januari

- [ ] 34. (2 jam) Lengkapi 9 bagian README, kredit aset, dan `LICENSE`; sesuaikan `docs/AGENT.md` dengan kode akhir. Draf dan `LICENSE` selesai 26 Desember; sisanya logo baru, tautan video, dan gambar baru dari butir 42
- [ ] Tanpa commit (1,5 jam): *deploy* ulang, lalu ulangi uji penerimaan
- [ ] Tanpa commit (1 jam): periksa kebenaran teknis draf proposal

### Senin 4 Januari (M5)

- [ ] 35. (0,5 jam) Tetapkan versi rilis dan catatan perubahan, lalu beri tag Git dan *deploy* tag itu
- Sisa hari: cadangan

### Selasa 5 Januari: berkas lomba, tanpa perubahan kode

- [ ] Tanpa commit (1 jam): dampingi perekaman video dan siapkan data demonya
- [ ] Tanpa commit (0,5 jam): pemeriksaan terakhir proposal
- [ ] Tanpa commit (0,5 jam): Surat Pernyataan Orisinalitas bertanda tangan dan bermeterai, termasuk deklarasi alat AI; maksimal 2 MB

### Rabu 6 Januari: pengumpulan

- [ ] Tanpa commit (2 jam): pukul 09.00 periksa situs, repositori, video, dan semua tautan dari jendela penyamaran; pukul 10.00 unggah 3 berkas dan 3 tautan; pukul 12.00 simpan bukti pengumpulan

Batas resmi pukul 23.59. Kode terkunci setelah itu.

## Ganti nama proyek (butir 45)

Nama "MovieFlix" terlalu dekat dengan Netflix. Sejak 26 Desember 2026 namanya **Cinaptic**. Alamatnya `cinaptic.digitify.my.id`.

**Kode, satu commit**
- [x] `APP_NAME`, `VITE_APP_NAME`, judul halaman, layout, footer, tiket yang diunduh, halaman error, dan nama panel admin
- [x] Nama perintah `cinaptic:*`. `movieflix:demo-daily` tetap dikenali, jadi cron di server tidak berhenti walaupun belum diganti
- [x] Email akun demo `@cinaptic.test`. Akun, teks, dan gambar demo yang sudah ada diubah oleh migrasi
- [x] Awalan kode booking `CNP-`. Booking lama tetap memakai `MVX-`
- [x] Job `deploy` dan test

**Dokumen dan aset**
- [x] README, CLAUDE.md, `docs/AGENT.md`, PLAN.md, dan berkas lokal di `docs/private/`
- [ ] Logo, `favicon.png`, `logo.svg`, dan `cinaptic-og.png`: dibuat anggota UI/UX, sumbernya dicatat di README

**GitHub dan server**, berurutan
- [x] *Deploy* commit ini. Setelah itu login admin demo memakai `admin@cinaptic.test`
- [x] Subdomain baru dengan HTTPS, diarahkan ke folder `public` yang sama
- [x] `APP_NAME`, `APP_URL`, dan nama pengirim email di `.env` server, lalu `php artisan optimize`
- [x] Alamat notifikasi di Midtrans, serta alamat balik login di Google dan Facebook
- [x] Nama repositori di GitHub; GitHub mengalihkan alamat lamanya. Perbarui `git remote` di laptop dan server
- [x] Commit kedua: alamat baru di README, dan alamat lama dialihkan lewat `public/.htaccess`. Jangan memakai menu Redirects di cPanel, karena menu itu mengubah `.htaccess` di server dan `deploy.sh` akan berhenti
- [x] Uji ulang: daftar akun, email, pembayaran, pindai tiket, dan Asisten
- [ ] Cron harian: pastikan jadwal baru tetap bertambah pada 27 Desember
- [ ] Terbitkan aplikasi Facebook setelah logo baru dipasang, paling lambat 3 Januari. Sebelum itu hanya akun yang terdaftar di aplikasinya yang bisa login lewat Facebook

**Tidak diganti:** riwayat commit, nama folder di laptop dan server, container, serta basis data lokal. Penonton dan juri tidak melihatnya, dan menggantinya hanya menambah risiko.

## Pekerjaan anggota lain (jamnya tidak masuk total)

| Tanggal | Anggota | Pekerjaan |
|---|---|---|
| 28-30 Des | 3 dan 4 | Kerangka proposal: masalah, pengguna, dampak, serta deklarasi fitur lama dan baru. Tanya 1-2 operator bioskop kecil sebagai bukti masalah |
| 31 Des - 2 Jan | 3 dan 4 | Isi proposal dari README dan `docs/AGENT.md`; tulis naskah video |
| Setelah butir 45, paling lambat mulai 28 Des, sampai 2 Jan | UI/UX | Logo baru dan butir 42; daftar tugasnya dikirim langsung oleh developer. Tinjau juga halaman Asisten, lalu beri masukan yang bisa diterapkan dalam 2 jam |
| 3 Jan | 3 dan 4 | Serahkan draf proposal ke developer untuk diperiksa |
| 4 Jan | 3 dan 4 | Latihan video di situs yang sudah di-*deploy* |
| 5 Jan | 3 dan 4 | Rekam video satu *take*, 90 detik - 3 menit, minimal 720p. Urutannya: instruksi, langkah tool yang terlihat, persetujuan, lalu harga checkout berubah |
| 5 Jan | 3 dan 4 | Proposal final PDF, maksimal 10 halaman isi dan 10 MB |
| 5 Jan | UI/UX | Poster 1080 x 1350 piksel, maksimal 5 MB, dengan kode QR yang terbuka tanpa login |

## Uji *shared hosting* (26 Desember)

**Tidak butuh kode agen.** Yang diuji adalah kemampuan *hosting*, jadi job percobaan cukup dikirim dari `php artisan tinker`. Batas waktunya **4 jam**.

- Pakai subdomain uji yang diberi kata sandi dan basis data baru berisi data fiktif. Hapus situs uji setelah selesai.
- Pakai kode setelah butir 6. Bila butir itu belum selesai, uji tetap bisa dijalankan dengan kode yang ada.
- Pastikan `.env` server tidak mengisi `DB_QUEUE_RETRY_AFTER` dengan angka di bawah 330 (bawaan sejak butir 18). Dengan nilai lama 90 detik, job panjang di H5 akan diambil lagi oleh cron berikutnya dan terlihat gagal.
- Bila tidak ada SSH, jalankan perintahnya lewat cron sekali jalan. `vendor/` dan `public/build/` diunggah dari komputer sendiri.

| # | Yang diuji | Cara | Lulus bila |
|---|---|---|---|
| H1 | Versi PHP | `php -v` dan `php -m` di web **dan** di cron | PHP 8.2-8.4 di keduanya, dengan `intl`, `zip`, `curl`, `mbstring`, `fileinfo`, `dom`, dan `pdo_mysql` |
| H2 | Struktur situs | Arahkan domain ke folder `public/`; buka `/.env` dan `/storage/logs/laravel.log` | Situs dan `/admin` terbuka lewat HTTPS; kedua berkas itu tidak bisa dibuka |
| H3 | Cron | Cron tiap menit yang menulis waktu ke log selama 15 menit | Minimal 14 dari 15 jalan; jeda terpanjang 2 menit |
| H4 | Antrean | Cron menjalankan `queue:work --stop-when-empty`; kirim 5 job pendek | Kelimanya selesai, masing-masing mulai dalam 90 detik |
| H5 | Batas waktu proses | Job yang tidur 240 detik dan menulis log setiap 10 detik, dijalankan cron dengan `--timeout=270 --tries=1`, 2 kali | Keduanya selesai tanpa dihentikan *hosting* |
| H6 | Koneksi ke Gemini | Dari proses cron: 1 permintaan *tool calling* lengkap dengan pengiriman balik hasil tool, 5 kali | 5 dari 5 berhasil, masing-masing di bawah 60 detik |

**Hasil 25 Desember 2026: semua lulus, jadi Cinaptic memakai *shared hosting*.**

| # | Hasil |
|---|---|
| H1 | PHP 8.4.29 di web dan di terminal, tanpa modul yang kurang |
| H2 | Situs dan `/admin` terbuka lewat HTTPS; `/.env` dan `/storage/logs/laravel.log` ditolak |
| H3 | 16 dari 16 menit, tanpa yang terlewat |
| H4 | Kelima job mulai dalam 53 detik |
| H5 | 2 dari 2 job berjalan penuh 240 detik |
| H6 | 5 dari 5 berhasil, 1-4 detik |

- Notifikasi pembayaran dari Midtrans *sandbox* sampai ke aplikasi, dan pesanannya menjadi lunas.
- Run agen pertama di server dengan Gemini selesai dalam 11 detik: 39 dari 39 jadwal sepi diusulkan. Satu usulan disetujui dan promonya terbentuk.
- Batas memori 256 MB. `flock` dan `pcntl` ada. Composer dan Node tidak ada, jadi `vendor/` dan `public/build/` dibuat di komputer sendiri.

Catat juga batas memori, `max_execution_time`, dan ada tidaknya `pcntl`, `proc_open`, serta `flock`. Ketiganya tidak menggugurkan, karena rancangan tidak bergantung padanya.

### Kapan pindah ke VPS

Pindah bila **salah satu** terjadi:

1. Ada uji H1-H6 yang gagal dan tidak bisa dibereskan lewat panel *hosting* dalam 1 jam.
2. Uji belum selesai pada 26 Desember pukul 18.00.
3. Setelah *deploy* 31 Desember, 2 dari 10 run agen gagal karena proses dihentikan *hosting* atau cron tidak jalan. Kegagalan dari Gemini tidak dihitung.
4. *Hosting* membatasi atau menangguhkan akun karena pemakaian proses.

Bila tidak ada yang terjadi, tetap di *shared hosting*. Jangan pindah karena alasan lain.

- Pindah menambah sekitar **5 jam** yang belum masuk total: menyiapkan server, HTTPS, basis data, worker, dan pencadangan. Kerjakan paling lambat 31 Desember, sebelum *deploy*; hari itu menjadi 12,5 jam.
- Batas akhir pindah: **3 Januari pukul 12.00**. Setelah itu, bila antrean bermasalah, jalankan `queue:work` lewat SSH saat demo dan gunakan laporan cadangan.
- Uji H1 dan H6 tetap diulang di VPS.
- Yang baru terbukti saat *deploy* 31 Desember: run agen sungguhan dari awal sampai akhir di server.

## Kalau masih ada waktu

Hanya dimulai bila M4 tercapai tepat waktu. Kerjakan sesuai urutan; jangan mulai yang tidak bisa selesai sebelum 2 Januari malam.

- [x] 38. (2,5 jam) Tambah halaman Riwayat agen yang hanya bisa dibaca
- [x] 39. (2,5 jam) Tambah tombol Ubah pada kartu usulan dengan validasi ulang

## Bila terlambat

Kurangi sesuai urutan ini:

1. Masukan tampilan (33): hanya yang menghalangi pemakaian, hemat sekitar 1,5 jam
2. Penyetelan *prompt* (31): 5 instruksi, bukan 10, hemat sekitar 1 jam

Jangan dikurangi: gerbang persetujuan dan validasi ulangnya, butir 2-8, S-25, test privasi, data fiktif, serta perintah demo harian.

## Dipangkas dari rencana sebelumnya

| Yang dilepas | Akibat |
|---|---|
| Artikel oleh AI: `get_movie_info`, `draft_article`, dan penerbitannya (butir 36-37) | Agen hanya mengusulkan promo; artikel tetap ditulis admin |
| CI menolak pelanggaran gaya (S-22) | Diperiksa manual sebelum commit |
| Tool `get_sales_summary` | Tidak dibutuhkan untuk usulan promo |

## Setelah pengumpulan

Setelah 6 Januari, kode dan fitur tidak boleh diubah. Yang masih boleh: memulai ulang server, *redeploy* commit yang sama, mengisi ulang kuota API, dan mengatur ulang akun demo.

- [ ] 7-19 Januari: periksa situs, jadwal demo, cron atau worker, dan kuota Gemini setiap hari
- [ ] 11 Januari: pengumuman finalis; konfirmasi kehadiran pada hari yang sama
- [ ] 16 Januari: *pitch deck*, bila lolos
- [ ] 17 Januari: final, bila lolos
- [ ] 19 Januari pukul 23.59: batas minimal situs tetap hidup. Panitia mengimbau sampai 30 Januari

## PERLU KONFIRMASI

1. Karya ini belum pernah memenangkan kompetisi apa pun (syarat guidebook).
2. Judul "Cinaptic" sudah didaftarkan ke panitia.
