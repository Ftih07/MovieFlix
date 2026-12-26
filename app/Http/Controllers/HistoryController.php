<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use App\Models\Booking;
use App\Services\BookingPaymentService;
use App\Services\MidtransConfig;

class HistoryController extends Controller
{
    public function index(BookingPaymentService $bookingPayment)
    {
        $bookingPayment->expireStale();

        $bookings = Booking::with([
            'showtime.movie',
            'showtime.studio',
            'tickets',
            'bookingProducts.product',
            'promo' // <-- (NEW) Jangan lupa load relasi promo biar bisa nampilin nama promonya
        ])
            ->where('user_id', auth()->id())
            ->latest()
            ->get()
            ->each(fn (Booking $booking) => $booking->setAttribute('pay_before', BookingPaymentService::payBefore($booking)));

        return Inertia::render('History/Index', [
            'bookings' => $bookings,
            ...MidtransConfig::pageProps(),
        ]);
    }
}
