<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\BookingProduct;
use App\Models\Category;
use App\Models\Movie;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\Studio;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Data demo SINTETIS untuk uji coba dan penjurian.
 *
 * Semua film, orang, produk, dan artikel di sini fiktif. Gambar dibuat sebagai SVG sederhana
 * oleh seeder ini sendiri (tanpa aset berhak cipta). Password akun demo dibuat acak setiap
 * kali seeder dijalankan dan hanya ditampilkan sekali di terminal; tidak ada password di repo.
 *
 * Jalankan lewat: php artisan movieflix:reset-demo
 */
class DemoSeeder extends Seeder
{
    /** Kredensial yang dibuat pada run terakhir: [peran, email, password]. */
    public static array $credentials = [];

    private const SEAT_PER_ROW = 10;

    /** Agen AI membandingkan jadwal dengan riwayat 28 hari dan menerima periode sampai 14 hari ke depan. */
    private const DAYS_BACK = 28;

    private const DAYS_AHEAD = 14;

    private array $customers = [];

    private array $products = [];

    public function run(): void
    {
        mt_srand(2026);
        self::$credentials = [];

        DB::transaction(function () {
            [$admin, $penonton1, $penonton2] = $this->users();
            $categories = $this->categories();
            [$nowShowing, $comingSoon] = $this->movies($categories);
            $studios = $this->studios();
            $this->products = $this->products();
            $promos = $this->promos();
            $this->showtimesAndSales($nowShowing, $studios);
            $this->penontonBookings($penonton1);
            $this->posts($admin, $penonton1, $penonton2, $nowShowing, $comingSoon);
            $penonton1->favorites()->attach([$nowShowing[0]->id, $nowShowing[2]->id]);
        });

        $this->command?->newLine();
        $this->command?->info('Akun demo (password hanya ditampilkan sekali, simpan sekarang):');
        $this->command?->table(['Peran', 'Email', 'Password'], self::$credentials);
    }

    // ------------------------------------------------------------------ akun

    private function users(): array
    {
        $make = function (string $name, string $email, string $role, bool $show) {
            $password = Str::password(14, symbols: false);
            $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => $role]);
            $user->forceFill(['email_verified_at' => now()])->save();
            if ($show) {
                self::$credentials[] = [$role === 'admin' ? 'Admin' : 'Customer', $email, $password];
            }

            return $user;
        };

        $admin = $make('Admin Demo', 'admin@movieflix.test', 'admin', true);
        $penonton1 = $make('Penonton Satu', 'penonton1@movieflix.test', 'customer', true);
        $penonton2 = $make('Penonton Dua', 'penonton2@movieflix.test', 'customer', true);

        // Pelanggan sintetis untuk riwayat penjualan (password acak, tidak ditampilkan).
        for ($i = 1; $i <= 12; $i++) {
            $this->customers[] = $make(sprintf('Pelanggan Demo %02d', $i), sprintf('pelanggan%02d@movieflix.test', $i), 'customer', false);
        }

        return [$admin, $penonton1, $penonton2];
    }

    // ------------------------------------------------------------------ katalog

    private function categories(): array
    {
        $out = [];
        foreach ([
            'Aksi' => 'Film laga dan petualangan.',
            'Drama' => 'Kisah keluarga, persahabatan, dan kehidupan.',
            'Komedi' => 'Film ringan untuk tertawa bersama.',
            'Horor' => 'Film seram dan menegangkan.',
            'Animasi' => 'Film animasi untuk semua umur.',
            'Keluarga' => 'Cocok ditonton bersama keluarga.',
            'Thriller' => 'Misteri dan ketegangan.',
            'Fiksi Ilmiah' => 'Teknologi, luar angkasa, dan masa depan.',
        ] as $name => $desc) {
            $out[$name] = Category::create(['name' => $name, 'description' => $desc]);
        }

        return $out;
    }

    private function movies(array $cat): array
    {
        $data = [
            // judul, durasi, usia, genre, warna, sinopsis, tayang?
            ['Senja di Pelabuhan Lama', 118, 'SU', ['Drama', 'Keluarga'], ['#7C2D12', '#F59E0B'], 'Seorang nelayan tua dan cucunya berusaha mempertahankan perahu keluarga ketika pelabuhan kecil mereka akan digusur.', true],
            ['Kurir Terakhir', 107, '17+', ['Aksi', 'Thriller'], ['#111827', '#DC2626'], 'Seorang kurir motor tanpa sengaja membawa paket yang diburu dua kelompok, dan hanya punya satu malam untuk mengantarnya.', true],
            ['Lantai Tujuh Belas', 98, '17+', ['Horor'], ['#0F172A', '#64748B'], 'Lift sebuah apartemen tua selalu berhenti di lantai tujuh belas, lantai yang tidak pernah ada di denah gedung.', true],
            ['Robo dan Rara', 95, 'SU', ['Animasi', 'Keluarga'], ['#0E7490', '#FDE047'], 'Robot pembersih yang rusak bersahabat dengan anak perempuan penjaga bengkel dan bersama-sama mencari suku cadang terakhir.', true],
            ['Galaksi Ketujuh', 126, '13+', ['Fiksi Ilmiah', 'Aksi'], ['#1E1B4B', '#A855F7'], 'Awak kapal kargo antarplanet harus memilih antara menyelamatkan muatan atau sinyal minta tolong dari planet yang tidak dikenal.', true],
            ['Tawa di Kampung Durian', 101, '13+', ['Komedi', 'Keluarga'], ['#365314', '#FACC15'], 'Lomba durian tingkat kecamatan berubah kacau ketika tiga keluarga bertetangga saling berebut gelar juara.', true],
            ['Jejak Hutan Larangan', 112, '17+', ['Thriller'], ['#052E16', '#22C55E'], 'Empat mahasiswa pecinta alam menemukan jalur yang tidak tercatat di peta, dan jalur itu seperti mengikuti mereka.', false],
            ['Detektif Pasar Malam', 99, '13+', ['Komedi', 'Thriller'], ['#4C0519', '#FB7185'], 'Penjual martabak yang hobi membaca cerita detektif menyelidiki hilangnya kotak uang paguyuban pasar malam.', false],
        ];
        $now = [];
        $soon = [];
        foreach ($data as $i => [$title, $dur, $age, $genres, $colors, $desc, $showing]) {
            $slug = Str::slug($title);
            $poster = "movie-posters/demo-{$slug}.svg";
            Storage::disk('public')->put($poster, $this->posterSvg($title, $genres, $age, $colors));
            $movie = Movie::create([
                'title' => $title,
                'slug' => $slug,
                'duration' => $dur,
                'description' => $desc.' (Film fiktif untuk data demo MovieFlix.)',
                'poster' => $poster,
                'trailer_url' => null,
                'age' => $age,
                'cast' => 'Pemeran fiktif '.($i + 1).'A, Pemeran fiktif '.($i + 1).'B, Pemeran fiktif '.($i + 1).'C',
                'director' => 'Sutradara Fiktif '.($i + 1),
                'writer' => 'Penulis Fiktif '.($i + 1),
                'production_company' => 'Kenanga Pictures (fiktif)',
                'producer' => 'Produser Fiktif '.($i + 1),
            ]);
            $movie->categories()->attach(array_map(fn ($g) => $cat[$g]->id, $genres));
            $showing ? $now[] = $movie : $soon[] = $movie;
        }

        return [$now, $soon];
    }

    private function studios(): array
    {
        return [
            Studio::create(['name' => 'Studio 1', 'capacity' => 60]),
            Studio::create(['name' => 'Studio 2', 'capacity' => 40]),
            Studio::create(['name' => 'Studio 3 Premiere', 'capacity' => 20]),
        ];
    }

    private function products(): array
    {
        $cats = [];
        foreach (['Popcorn', 'Minuman', 'Paket'] as $c) {
            $cats[$c] = ProductCategory::create(['name' => $c]);
        }
        $items = [
            ['Popcorn', 'Popcorn Asin Reguler', 30000, 'Popcorn asin ukuran reguler.', '#F59E0B'],
            ['Popcorn', 'Popcorn Karamel Besar', 45000, 'Popcorn karamel ukuran besar.', '#B45309'],
            ['Popcorn', 'Nachos Keju', 35000, 'Keripik nachos dengan saus keju.', '#EAB308'],
            ['Minuman', 'Air Mineral', 10000, 'Air mineral botol 600 ml.', '#0EA5E9'],
            ['Minuman', 'Teh Melati Dingin', 15000, 'Teh melati dengan es.', '#65A30D'],
            ['Minuman', 'Soda Jeruk', 20000, 'Minuman soda rasa jeruk.', '#F97316'],
            ['Paket', 'Paket Berdua', 85000, '2 popcorn reguler dan 2 minuman pilihan.', '#DC2626'],
        ];
        $out = [];
        foreach ($items as [$c, $name, $price, $desc, $color]) {
            $img = 'products/demo-'.Str::slug($name).'.svg';
            Storage::disk('public')->put($img, $this->productSvg($name, $color));
            $out[] = Product::create(['product_category_id' => $cats[$c]->id, 'name' => $name, 'image' => $img, 'price' => $price, 'description' => $desc]);
        }

        return $out;
    }

    private function promos(): array
    {
        $make = function (array $attr, array $rules = []) {
            $promo = Promo::create($attr);
            foreach ($rules as $type => $value) {
                $promo->rules()->create(['rule_type' => $type, 'rule_value' => (string) $value]);
            }

            return $promo;
        };

        return [
            $make(['code' => 'HEMAT20', 'name' => 'Hemat 20%', 'description' => 'Diskon 20% (maks. Rp25.000) untuk belanja minimal Rp100.000.',
                'discount_type' => 'percentage', 'discount_value' => 20, 'max_discount' => 25000,
                'start_date' => now()->subDays(3)->startOfDay(), 'end_date' => now()->addDays(30)->endOfDay(), 'quota' => 50],
                ['min_purchase_amount' => 100000]),
            $make(['code' => null, 'name' => 'Nonton Bertiga', 'description' => 'Potongan otomatis Rp15.000 untuk pembelian minimal 3 tiket.',
                'discount_type' => 'fixed', 'discount_value' => 15000, 'max_discount' => null,
                'start_date' => now()->subDays(3)->startOfDay(), 'end_date' => now()->addDays(30)->endOfDay(), 'quota' => null],
                ['min_ticket_qty' => 3]),
            $make(['code' => 'SELASAHEMAT', 'name' => 'Selasa Hemat', 'description' => 'Diskon 25% (maks. Rp20.000) untuk transaksi pada hari Selasa.',
                'discount_type' => 'percentage', 'discount_value' => 25, 'max_discount' => 20000,
                'start_date' => now()->subDays(3)->startOfDay(), 'end_date' => now()->addDays(60)->endOfDay(), 'quota' => 100],
                ['specific_day' => 'Tuesday']),
            $make(['code' => 'LAMA10', 'name' => 'Promo Lama (kedaluwarsa)', 'description' => 'Untuk uji promo yang sudah berakhir.',
                'discount_type' => 'fixed', 'discount_value' => 10000, 'max_discount' => null,
                'start_date' => now()->subDays(60), 'end_date' => now()->subDays(30), 'quota' => 100]),
            $make(['code' => 'HABIS', 'name' => 'Promo Kuota Habis', 'description' => 'Untuk uji promo yang kuotanya sudah habis.',
                'discount_type' => 'fixed', 'discount_value' => 10000, 'max_discount' => null,
                'start_date' => now()->subDays(3), 'end_date' => now()->addDays(30), 'quota' => 0]),
        ];
    }

    // ------------------------------------------------------------------ jadwal dan penjualan

    private function showtimesAndSales(array $movies, array $studios): void
    {
        // [jam mulai, okupansi dasar] per studio. Matinee sengaja sepi agar ada "jadwal sepi".
        $slots = [
            0 => [['12:00', 0.10], ['14:45', 0.22], ['17:30', 0.45], ['20:15', 0.65]],
            1 => [['12:00', 0.08], ['14:45', 0.20], ['17:30', 0.40], ['20:15', 0.60]],
            2 => [['13:00', 0.15], ['16:00', 0.30], ['19:30', 0.62]],
        ];
        $popularity = [1.15, 1.0, 0.9, 0.85, 0.75, 1.05];

        for ($d = -self::DAYS_BACK; $d <= self::DAYS_AHEAD; $d++) {
            $date = now()->startOfDay()->addDays($d);
            $weekend = in_array($date->dayOfWeekIso, [5, 6, 7], true);
            foreach ($studios as $si => $studio) {
                foreach ($slots[$si] as $ti => [$start, $baseOcc]) {
                    $mi = ($d + self::DAYS_BACK + $si * 2 + $ti) % count($movies);
                    $movie = $movies[$mi];
                    $startAt = $date->copy()->setTimeFromTimeString($start);
                    $price = ($si === 2 ? 65000 : 40000) + ($weekend ? 10000 : 0) + ($ti === count($slots[$si]) - 1 ? 5000 : 0) - ($ti === 0 && ! $weekend ? 5000 : 0);
                    $showtime = Showtime::create([
                        'movie_id' => $movie->id,
                        'studio_id' => $studio->id,
                        'show_date' => $date->toDateString(),
                        'start_time' => $startAt->format('H:i:s'),
                        'end_time' => $startAt->copy()->addMinutes($movie->duration)->format('H:i:s'),
                        'price' => $price,
                    ]);

                    $occ = $baseOcc * $popularity[$mi] * ($weekend ? 1.35 : 1.0) + (mt_rand(-8, 8) / 100);
                    if ($startAt->isFuture()) {
                        // Jadwal mendatang baru sebagian terjual; makin dekat makin penuh.
                        $daysAhead = max(0, $d);
                        $occ *= max(0.2, 0.85 - 0.12 * $daysAhead);
                    }
                    $seatsToSell = (int) round(min(0.95, max(0.0, $occ)) * $studio->capacity);
                    $this->sellSeats($showtime, $startAt, $studio->capacity, $seatsToSell);
                }
            }
        }
    }

    private function sellSeats(Showtime $showtime, Carbon $startAt, int $capacity, int $seats): void
    {
        $free = $this->seatCodes($capacity);
        shuffle($free);
        $past = $startAt->isPast();

        while ($seats > 0 && count($free) > 0) {
            $r = mt_rand(1, 100);
            $qty = min($seats, $r <= 25 ? 1 : ($r <= 70 ? 2 : ($r <= 85 ? 3 : 4)));
            $seatCodes = array_splice($free, 0, $qty);
            $seats -= $qty;

            $boughtAt = $startAt->copy()->subMinutes(mt_rand(30, 3 * 24 * 60));
            if ($boughtAt->isFuture()) {
                // Disebar seminggu ke belakang supaya omzet hari ini tidak melonjak
                $boughtAt = now()->subMinutes(mt_rand(5, 7 * 24 * 60));
            }
            $failed = mt_rand(1, 100) <= 6;
            $user = $this->customers[array_rand($this->customers)];
            $snacks = [];
            if (mt_rand(1, 100) <= 40) {
                $snacks[] = [$this->products[array_rand($this->products)], mt_rand(1, 2)];
            }

            $this->createBooking($user, $showtime, $seatCodes, $snacks, $boughtAt, $failed ? 'failed' : 'paid', $past);
        }
    }

    /** Booking milik penonton1 untuk uji riwayat, QR, dan Scan Ticket. */
    private function penontonBookings(User $penonton1): void
    {
        $pick = function (int $daysFromToday, string $after) {
            return Showtime::whereDate('show_date', now()->addDays($daysFromToday)->toDateString())
                ->where('start_time', '>=', $after)->orderBy('start_time')->first();
        };
        $popcorn = $this->products[0];
        $drink = $this->products[4];

        if ($past = $pick(-3, '17:00:00')) {
            $this->createBooking($penonton1, $past, $this->freeSeats($past, 2), [[$popcorn, 1]],
                Carbon::parse($past->show_date)->setTimeFromTimeString('12:00'), 'paid', true);
        }
        if ($next = $pick(1, '17:00:00')) {
            $this->createBooking($penonton1, $next, $this->freeSeats($next, 2), [[$popcorn, 1], [$drink, 2]],
                now()->subHour(), 'paid', false);
        }
    }

    private function createBooking(User $user, Showtime $showtime, array $seats, array $snacks, Carbon $at, string $status, bool $past): void
    {
        $ticketTotal = $showtime->price * count($seats);
        $snackTotal = array_sum(array_map(fn ($s) => $s[0]->price * $s[1], $snacks));
        $total = $ticketTotal + $snackTotal;

        $booking = Booking::create([
            'user_id' => $user->id,
            'showtime_id' => $showtime->id,
            'booking_code' => 'MVX-'.$at->format('Ymd').'-'.strtoupper(Str::random(5)),
            'subtotal_amount' => $total,
            'discount_amount' => 0,
            'points_used' => 0,
            'points_discount_amount' => 0,
            'points_earned' => $status === 'paid' ? intdiv($total, 50000) : 0,
            'total_amount' => $total,
            'status' => 'pending',
            'created_at' => $at,
            'updated_at' => $at,
        ]);
        // insert() sekaligus, karena kedua model ini tidak punya event dan barisnya ribuan
        Ticket::insert(array_map(fn (string $seat) => [
            'booking_id' => $booking->id,
            'seat_code' => $seat,
            'ticket_code' => 'TKT-'.strtoupper(Str::random(8)),
            'status' => $past && $status === 'paid' ? 'used' : 'valid',
            'created_at' => $at,
            'updated_at' => $at,
        ], $seats));
        BookingProduct::insert(array_map(fn (array $snack) => [
            'booking_id' => $booking->id,
            'product_id' => $snack[0]->id,
            'quantity' => $snack[1],
            'price' => $snack[0]->price,
            'status' => $past && $status === 'paid' ? 'claimed' : 'unclaimed',
            'created_at' => $at,
            'updated_at' => $at,
        ], $snacks));

        // Ubah status lewat model agar event "paid" (poin) berjalan seperti pembayaran asli.
        $booking->status = $status;
        $booking->payment_type = $status === 'paid' ? ['qris', 'gopay', 'bank_transfer'][mt_rand(0, 2)] : null;
        $booking->updated_at = $at->copy()->addMinutes(3);
        $booking->save();
    }

    private function seatCodes(int $capacity): array
    {
        $codes = [];
        for ($i = 0; $i < $capacity; $i++) {
            $codes[] = chr(65 + intdiv($i, self::SEAT_PER_ROW)).(($i % self::SEAT_PER_ROW) + 1);
        }

        return $codes;
    }

    private function freeSeats(Showtime $showtime, int $n): array
    {
        $taken = Ticket::whereHas('booking', fn ($q) => $q->where('showtime_id', $showtime->id)->whereIn('status', ['paid', 'pending']))
            ->pluck('seat_code')->all();
        $free = array_values(array_diff($this->seatCodes($showtime->studio->capacity), $taken));

        return array_slice($free, 0, $n);
    }

    // ------------------------------------------------------------------ artikel

    private function posts(User $admin, User $p1, User $p2, array $movies, array $soon): void
    {
        $make = function (array $attr) use ($admin) {
            $slug = Str::slug($attr['title']);
            $thumb = "post-thumbnails/demo-{$slug}.svg";
            Storage::disk('public')->put($thumb, $this->thumbSvg($attr['title'], $attr['type']));

            return Post::create($attr + [
                'author_id' => $admin->id,
                'slug' => $slug,
                'thumbnail' => $thumb,
                'meta_title' => $attr['title'],
                'meta_description' => $attr['excerpt'],
                'read_time' => 2,
            ]);
        };

        $a1 = $make(['type' => 'article', 'title' => 'Di Balik Layar Senja di Pelabuhan Lama', 'movie_id' => $movies[0]->id,
            'excerpt' => 'Cerita tentang keluarga nelayan yang mempertahankan perahu terakhirnya. Sekarang tayang di Studio 1.',
            'content' => '<p><strong>Senja di Pelabuhan Lama</strong> adalah film fiktif untuk data demo MovieFlix. Film ini bercerita tentang seorang nelayan tua dan cucunya.</p><p>Jadwal tayang tersedia setiap hari. Gunakan kode <strong>HEMAT20</strong> untuk diskon 20% bila belanja minimal Rp100.000.</p>',
            'status' => 'published', 'is_featured' => true, 'published_at' => now()->subDays(5)]);
        $a2 = $make(['type' => 'promo', 'title' => 'Promo HEMAT20: Diskon 20 Persen untuk Belanja Rp100.000', 'movie_id' => null,
            'excerpt' => 'Diskon 20% (maksimal Rp25.000) dengan kode HEMAT20. Kuota 50 transaksi.',
            'content' => '<p>Masukkan kode <strong>HEMAT20</strong> saat checkout. Berlaku untuk transaksi minimal Rp100.000 (tiket dan snack), maksimal potongan Rp25.000, selama kuota masih ada.</p>',
            'status' => 'published', 'is_featured' => true, 'published_at' => now()->subDays(3)]);
        $make(['type' => 'promo', 'title' => 'Nonton Bertiga Lebih Hemat', 'movie_id' => null,
            'excerpt' => 'Beli minimal 3 tiket sekaligus, potongan Rp15.000 otomatis tanpa kode.',
            'content' => '<p>Pilih minimal 3 kursi dalam satu transaksi. Potongan <strong>Rp15.000</strong> langsung terpasang tanpa perlu kode.</p>',
            'status' => 'published', 'is_featured' => false, 'published_at' => now()->subDays(2)]);
        $make(['type' => 'article', 'title' => 'Tips Memilih Kursi di Studio 3 Premiere', 'movie_id' => null,
            'excerpt' => 'Studio 3 hanya punya 20 kursi. Ini cara memilih kursi yang paling nyaman.',
            'content' => '<p>Studio 3 Premiere memiliki dua baris kursi (A dan B). Baris B bagian tengah memberi sudut pandang terbaik ke layar.</p>',
            'status' => 'published', 'is_featured' => false, 'published_at' => now()->subDay()]);
        $make(['type' => 'article', 'title' => 'Draf Jadwal Spesial Akhir Pekan', 'movie_id' => null,
            'excerpt' => 'Draf internal, belum tampil untuk penonton.',
            'content' => '<p>Draf artikel untuk uji status draft.</p>', 'status' => 'draft', 'is_featured' => false]);
        $make(['type' => 'article', 'title' => 'Segera Tayang: Jejak Hutan Larangan', 'movie_id' => $soon[0]->id ?? null,
            'excerpt' => 'Thriller petualangan yang akan segera tayang.',
            'content' => '<p>Artikel terjadwal untuk uji fitur terbit otomatis.</p>', 'status' => 'draft', 'is_featured' => false,
            'scheduled_at' => now()->addDays(2)->setTime(9, 0)]);

        $c = PostComment::create(['post_id' => $a1->id, 'user_id' => $p1->id, 'content' => 'Filmnya hangat sekali, cocok ditonton bersama keluarga.']);
        PostComment::create(['post_id' => $a1->id, 'user_id' => $p2->id, 'parent_id' => $c->id, 'content' => 'Setuju, adegan di dermaganya bagus.']);
        $a1->likes()->attach($p1->id);
        $a2->savedBy()->attach($p1->id);
    }

    // ------------------------------------------------------------------ gambar SVG sintetis

    private function posterSvg(string $title, array $genres, string $age, array $c): string
    {
        $lines = $this->wrap(mb_strtoupper($title), 12);
        $y = 300 - (count($lines) - 1) * 27;
        $text = '';
        foreach ($lines as $i => $line) {
            $text .= '<text x="200" y="'.($y + $i * 54).'" font-size="44" font-weight="800" text-anchor="middle" fill="#fff" font-family="sans-serif">'.e($line).'</text>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 600" width="400" height="600">'
            .'<defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="'.$c[0].'"/><stop offset="1" stop-color="'.$c[1].'"/></linearGradient></defs>'
            .'<rect width="400" height="600" fill="url(#g)"/>'
            .'<circle cx="320" cy="110" r="70" fill="#fff" opacity="0.12"/><circle cx="80" cy="500" r="110" fill="#000" opacity="0.15"/>'
            .$text
            .'<text x="200" y="470" font-size="18" text-anchor="middle" fill="#fff" opacity="0.85" font-family="sans-serif">'.e(implode(' · ', $genres)).'</text>'
            .'<rect x="170" y="490" width="60" height="28" rx="6" fill="none" stroke="#fff" stroke-width="2" opacity="0.85"/>'
            .'<text x="200" y="510" font-size="16" font-weight="700" text-anchor="middle" fill="#fff" font-family="sans-serif">'.e($age).'</text>'
            .'<text x="200" y="575" font-size="13" text-anchor="middle" fill="#fff" opacity="0.7" font-family="sans-serif">FILM FIKTIF · DATA DEMO MOVIEFLIX</text>'
            .'</svg>';
    }

    private function productSvg(string $name, string $color): string
    {
        $lines = $this->wrap($name, 14);
        $text = '';
        foreach ($lines as $i => $line) {
            $text .= '<text x="200" y="'.(300 + $i * 34).'" font-size="30" font-weight="700" text-anchor="middle" fill="#fff" font-family="sans-serif">'.e($line).'</text>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400" width="400" height="400">'
            .'<rect width="400" height="400" fill="'.$color.'"/>'
            .'<circle cx="200" cy="160" r="80" fill="#fff" opacity="0.25"/><circle cx="200" cy="160" r="45" fill="#fff" opacity="0.35"/>'
            .$text.'</svg>';
    }

    private function thumbSvg(string $title, string $type): string
    {
        $lines = $this->wrap($title, 30);
        $text = '';
        foreach ($lines as $i => $line) {
            $text .= '<text x="80" y="'.(260 + $i * 64).'" font-size="54" font-weight="800" fill="#fff" font-family="sans-serif">'.e($line).'</text>';
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1200 630" width="1200" height="630">'
            .'<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#450A0A"/><stop offset="1" stop-color="#DC2626"/></linearGradient></defs>'
            .'<rect width="1200" height="630" fill="url(#g)"/>'
            .'<text x="80" y="150" font-size="28" letter-spacing="4" fill="#FECACA" font-family="sans-serif">'.($type === 'promo' ? 'PROMO' : 'ARTIKEL').' · MOVIEFLIX DEMO</text>'
            .$text.'</svg>';
    }

    private function wrap(string $text, int $width): array
    {
        return explode("\n", wordwrap($text, $width, "\n", true));
    }
}
