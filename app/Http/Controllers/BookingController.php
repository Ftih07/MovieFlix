<?php

namespace App\Http\Controllers;

use App\Models\Showtime;
use App\Models\Booking;
use App\Models\User;
use App\Models\ProductCategory;
use App\Models\SnackOrder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Services\BookingPaymentService;
use App\Services\MidtransConfig;
use App\Services\PromoService;
use App\Services\SeatService;
use App\Services\SnackOrderService;

class BookingController extends Controller
{
    // 1. Nampilin UI Milih Kursi
    public function show(Showtime $showtime, SeatService $seatService, BookingPaymentService $bookingPayment)
    {
        // --- VALIDASI WAKTU TAYANG ---
        $endTime = Carbon::parse($showtime->show_date . ' ' . $showtime->end_time);

        if (now()->greaterThan($endTime)) {
            return redirect()->route('movies.index')
                ->with('error', 'Maaf, jadwal tayang film ini sudah berakhir.');
        }

        if ($showtime->canceled_at !== null) {
            return redirect()->route('movies.index')->with('message', 'Maaf, jadwal ini dibatalkan.');
        }

        $bookingPayment->expireStale();
        $showtime->load(['movie', 'studio']);

        return Inertia::render('Booking/SeatSelection', [
            'showtime' => $showtime,
            'seatRows' => $showtime->studio->seatRows(),
            'bookedSeats' => $seatService->taken($showtime),
            'maxSeats' => SeatService::MAX_SEATS,
            ...MidtransConfig::pageProps(),
        ]);
    }

    // 2. Nampilin UI Milih Snack
    public function snackSelection(Request $request, Showtime $showtime, BookingPaymentService $bookingPayment, PromoService $promoService)
    {
        $promoService->expirePoints($request->user());
        $endTime = Carbon::parse($showtime->show_date . ' ' . $showtime->end_time);
        if (now()->greaterThan($endTime)) {
            return redirect()->route('movies.index')
                ->with('error', 'Maaf, jadwal tayang film ini sudah berakhir.');
        }

        if ($showtime->canceled_at !== null) {
            return redirect()->route('movies.index')->with('message', 'Maaf, jadwal ini dibatalkan.');
        }

        $selectedSeats = $request->input('seats', []);

        if (empty($selectedSeats)) {
            return redirect()->route('booking.show', $showtime->id)
                ->with('error', 'Pilih kursi terlebih dahulu.');
        }

        // Poin dan kuota promo dari pesanan yang ditinggalkan dilepas dulu
        $bookingPayment->expireStale();
        $showtime->load(['movie', 'studio']);
        $categories = ProductCategory::with('products')->get();

        // (NEW) Ambil daftar promo yang lagi aktif buat ditampilin di modal
        $activePromos = \App\Models\Promo::available()
            ->whereNotNull('code') // Cuma ambil promo yang butuh input kode
            ->get()
            // Kode yang pasti ditolak di jadwal ini tidak perlu ditawarkan
            ->filter(fn ($promo) => $promo->appliesToShowtime($showtime))
            ->values();

        return Inertia::render('Booking/SnackSelection', [
            'showtime' => $showtime,
            'selectedSeats' => $selectedSeats,
            'categories' => $categories,
            'activePromos' => $activePromos, // (NEW) Lempar ke frontend
            'maxSnackQuantity' => SnackOrderService::MAX_QUANTITY,
            ...MidtransConfig::pageProps(),
        ]);
    }

    // (NEW) Method untuk preview kalkulasi harga real-time di frontend
    public function calculateCheckout(Request $request, Showtime $showtime, PromoService $promoService, SnackOrderService $snackOrder)
    {
        $request->validate([
            ...SeatService::rules($showtime),
            ...SnackOrderService::rules(),
            'promo_code' => 'nullable|string',
            'use_points' => 'boolean'
        ], [...SeatService::messages(), ...SnackOrderService::messages()]);

        $user = auth()->user();
        $seatsTotal = count($request->seats) * $showtime->price;

        // Harga snack diambil dari basis data, bukan dari browser
        $snacksTotal = $snackOrder->total($snackOrder->resolve($request->snacks));

        $subtotal = $seatsTotal + $snacksTotal;

        $calcResult = $promoService->calculate(
            $subtotal,
            count($request->seats),
            $request->promo_code,
            $request->use_points ?? false,
            $user,
            $showtime
        );

        if (isset($calcResult['error'])) {
            return response()->json(['message' => $calcResult['error']], 422);
        }

        return response()->json($calcResult);
    }

    // 3. Proses Checkout utama
    public function checkout(Request $request, Showtime $showtime, PromoService $promoService, SnackOrderService $snackOrder, SeatService $seatService, BookingPaymentService $bookingPayment)
    {
        $endTime = \Carbon\Carbon::parse($showtime->show_date . ' ' . $showtime->end_time);
        if (now()->greaterThan($endTime)) {
            return response()->json(['message' => 'Jadwal tayang sudah berakhir. Transaksi tidak dapat dilanjutkan.'], 422);
        }

        $request->validate([
            ...SeatService::rules($showtime),
            ...SnackOrderService::rules(),
            'promo_code' => 'nullable|string',
            'use_points' => 'boolean'
        ], [...SeatService::messages(), ...SnackOrderService::messages()]);

        $user = auth()->user();

        // Hitung Total Harga
        $seatsTotal = count($request->seats) * $showtime->price;
        // Harga snack diambil dari basis data, bukan dari browser
        $snackLines = $snackOrder->resolve($request->snacks);
        $snacksTotal = $snackOrder->total($snackLines);

        $subtotal = $seatsTotal + $snacksTotal;

        $bookingCode = 'MVX-' . date('Ymd') . '-' . strtoupper(Str::random(5));

        // Kursi, poin, dan kuota promo yang tidak jadi dibayar dilepas dulu, sebelum jadwalnya dikunci
        $bookingPayment->expireStale();

        // Kursi, poin, dan kuota dicek lalu disimpan sekaligus; bila salah satunya sudah diambil, tidak ada yang tersimpan
        $booking = $seatService->reserve($showtime, $request->seats, $user->id, $promoService->limitedPromoIds(), function () use ($request, $user, $showtime, $bookingCode, $subtotal, $promoService, $snackOrder, $snackLines) {
            $calcResult = $promoService->calculate(
                $subtotal,
                count($request->seats),
                $request->promo_code,
                $request->use_points ?? false,
                User::findOrFail($user->id), // Saldo setelah dikunci, bukan saat halaman dibuka
                $showtime
            );

            if (isset($calcResult['error'])) {
                throw new HttpResponseException(response()->json(['message' => $calcResult['error']], 422));
            }

            $booking = Booking::create([
                'user_id' => $user->id,
                'showtime_id' => $showtime->id,
                'promo_id' => $calcResult['promo_id'],
                'booking_code' => $bookingCode,
                'subtotal_amount' => $calcResult['subtotal'],
                'discount_amount' => $calcResult['discount_amount'],
                'points_used' => $calcResult['points_used'],
                'points_discount_amount' => $calcResult['points_discount'],
                'points_earned' => $calcResult['points_earned'],
                'total_amount' => $calcResult['total_amount'],
                'status' => 'pending',
            ]);

            $snackOrder->store($booking->id, $snackLines);

            return $booking;
        });

        // --- KONFIGURASI MIDTRANS ---
        MidtransConfig::apply();

        // BYPASS JIKA TOTAL RP 0
        if ($booking->total_amount <= 0) {
            // Poin dan kuota promo dipotong oleh event 'updated' milik Booking
            $bookingPayment->markPaid($booking);
            return response()->json(['redirect' => route('history.index')]);
        }

        $params = [
            'transaction_details' => [
                'order_id' => $booking->booking_code,
                'gross_amount' => $booking->total_amount,
            ],
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
            ],
            'expiry' => BookingPaymentService::expiry($booking),
            'callbacks' => [
                'finish' => route('history.index'),
            ]
        ];

        try {
            $snapToken = \Midtrans\Snap::getSnapToken($params);
        } catch (\Exception $e) {
            report($e);
            // Lepaskan kursinya, karena booking ini tidak akan pernah bisa dibayar
            $booking->update(['status' => 'failed']);

            return response()->json(['message' => 'Layanan pembayaran sedang bermasalah. Coba lagi beberapa saat.'], 502);
        }

        $booking->update(['snap_token' => $snapToken]);

        return response()->json(['snap_token' => $snapToken, 'booking_id' => $booking->id]);
    }

    // Dipanggil setelah popup ditutup. Server menanyakan statusnya sendiri ke Midtrans, jadi tiket
    // langsung lunas walaupun webhook terlambat atau, di komputer lokal, tidak pernah sampai.
    public function confirmBooking(Booking $booking, BookingPaymentService $bookingPayment)
    {
        $this->ensureOwnBooking($booking);

        if ($booking->status !== 'paid') {
            MidtransConfig::apply();

            try {
                $booking = $bookingPayment->applyStatus($booking, \Midtrans\Transaction::status($booking->booking_code));
            } catch (\Exception $e) {
                // 404 berarti pembeli belum memilih cara bayar
                if ($e->getCode() !== 404) {
                    report($e);
                }
            }
        }

        return response()->json(['status' => $booking->status]);
    }

    // ==========================================
    // LOGIC BELI SNACK MENYUSUL (DARI HISTORY)
    // ==========================================

    // 1. Nampilin Halaman Katalog Snack
    public function addSnackSusulan(Booking $booking)
    {
        $this->ensureOwnBooking($booking);

        if (! $this->canAddSnacks($booking)) {
            return redirect()->route('history.index')
                ->with('message', 'F&B hanya bisa ditambah ke tiket yang sudah lunas dan belum lewat.');
        }

        // Kirim seperlunya saja; jangan kirim model booking utuh ke browser
        return Inertia::render('Booking/AddSnackSusulan', [
            'booking' => [
                'id' => $booking->id,
                'booking_code' => $booking->booking_code,
                'showtime' => ['movie' => ['title' => $booking->showtime->movie->title]],
            ],
            'categories' => ProductCategory::with('products')->get(),
            'maxSnackQuantity' => SnackOrderService::MAX_QUANTITY,
            ...MidtransConfig::pageProps(),
        ]);
    }

    // 2. Catat pesanan snack sebagai pending, lalu bikin transaksi Midtrans-nya
    public function checkoutSnackSusulan(Request $request, Booking $booking, SnackOrderService $snackOrder)
    {
        $this->ensureOwnBooking($booking);

        if (! $this->canAddSnacks($booking)) {
            return response()->json(['message' => 'F&B hanya bisa ditambah ke tiket yang sudah lunas dan belum lewat.'], 422);
        }

        $request->validate(SnackOrderService::rules(required: true), SnackOrderService::messages());

        $order = $snackOrder->createPending($booking, $snackOrder->resolve($request->snacks));

        MidtransConfig::apply();

        $params = [
            'transaction_details' => [
                'order_id' => $order->order_code,
                'gross_amount' => $order->total_amount,
            ],
            'customer_details' => [
                'first_name' => auth()->user()->name,
                'email' => auth()->user()->email,
            ],
            // PENTING: Pake jurus 1 buat bypass redirect Midtrans
            'callbacks' => [
                'finish' => route('history.index'),
            ]
        ];

        try {
            $snapToken = \Midtrans\Snap::getSnapToken($params);
        } catch (\Exception $e) {
            report($e);
            $order->update(['status' => 'failed']);

            return response()->json(['message' => 'Layanan pembayaran sedang bermasalah. Coba lagi beberapa saat.'], 502);
        }

        return response()->json(['snap_token' => $snapToken, 'order_code' => $order->order_code]);
    }

    // 3. Dipanggil setelah popup sukses. Server menanyakan statusnya sendiri ke Midtrans,
    //    jadi isi permintaan dari browser tidak pernah dipercaya.
    public function confirmSnackSusulan(Booking $booking, SnackOrder $snackOrder, SnackOrderService $service)
    {
        $this->ensureOwnBooking($booking);

        if ($snackOrder->status !== 'paid') {
            MidtransConfig::apply();

            try {
                $snackOrder = $service->applyPaymentStatus($snackOrder, \Midtrans\Transaction::status($snackOrder->order_code));
            } catch (\Exception $e) {
                // Webhook tetap akan memprosesnya
                report($e);
            }
        }

        return response()->json(['status' => $snackOrder->status]);
    }

    private function ensureOwnBooking(Booking $booking): void
    {
        abort_unless((int) $booking->user_id === (int) auth()->id(), 404);
    }

    private function canAddSnacks(Booking $booking): bool
    {
        $endTime = Carbon::parse($booking->showtime->show_date . ' ' . $booking->showtime->end_time);

        return $booking->status === 'paid' && now()->lessThanOrEqualTo($endTime);
    }
}
