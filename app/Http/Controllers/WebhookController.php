<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\SnackOrder;
use App\Services\BookingPaymentService;
use App\Services\MidtransConfig;
use App\Services\SnackOrderService;

class WebhookController extends Controller
{
    public function handle(Request $request, SnackOrderService $snackOrderService, BookingPaymentService $bookingPayment)
    {
        MidtransConfig::apply();

        $notifiedId = $request->input('transaction_id');
        if (! is_string($notifiedId) || ! preg_match('/^[A-Za-z0-9-]+$/', $notifiedId)) {
            return response()->json(['message' => 'Notifikasi tidak valid'], 400);
        }

        // Isi notifikasi tidak dipercaya; statusnya selalu diambil ulang dari Midtrans
        try {
            $notif = \Midtrans\Transaction::status($notifiedId);
        } catch (\Exception $e) {
            // 404 berarti ID-nya tidak ada di Midtrans, jadi tidak perlu memenuhi log
            if ($e->getCode() !== 404) {
                report($e);
            }

            return response()->json(['message' => 'Status transaksi tidak bisa diperiksa'], 400);
        }

        $orderId = $notif->order_id ?? ''; // booking_code tiket, atau order_code snack menyusul

        // Pesanan snack menyusul punya alurnya sendiri
        if (str_starts_with($orderId, SnackOrder::CODE_PREFIX)) {
            $snackOrder = SnackOrder::where('order_code', $orderId)->first();
            if (! $snackOrder) return response()->json(['message' => 'Transaksi tidak ditemukan'], 404);

            $snackOrderService->applyPaymentStatus($snackOrder, $notif);

            return response()->json(['message' => 'Status berhasil diupdate!']);
        }

        // Cari transaksi di database
        $booking = Booking::where('booking_code', $orderId)->first();
        if (!$booking) return response()->json(['message' => 'Transaksi tidak ditemukan'], 404);

        $bookingPayment->applyStatus($booking, $notif);

        return response()->json(['message' => 'Status berhasil diupdate!']);
    }
}
