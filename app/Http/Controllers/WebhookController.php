<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\SnackOrder;
use App\Services\SnackOrderService;

class WebhookController extends Controller
{
    public function handle(Request $request, SnackOrderService $snackOrderService)
    {
        // Konfigurasi Midtrans
        \Midtrans\Config::$serverKey = env('MIDTRANS_SERVER_KEY');
        \Midtrans\Config::$isProduction = env('MIDTRANS_IS_PRODUCTION', false);

        $notifiedId = $request->input('transaction_id');
        if (! is_string($notifiedId) || ! preg_match('/^[A-Za-z0-9-]+$/', $notifiedId)) {
            return response()->json(['message' => 'Notifikasi tidak valid'], 400);
        }

        // Isi notifikasi tidak dipercaya; statusnya selalu diambil ulang dari Midtrans
        try {
            $notif = \Midtrans\Transaction::status($notifiedId);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }

        $transactionStatus = $notif->transaction_status ?? null;
        $orderId = $notif->order_id ?? ''; // booking_code tiket, atau order_code snack menyusul
        $paymentType = $notif->payment_type ?? null;
        $transactionId = $notif->transaction_id ?? null;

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

        // Update status berdasarkan laporan Midtrans
        if ($transactionStatus == 'capture' || $transactionStatus == 'settlement') {
            $booking->update([
                'status' => 'paid',
                'payment_type' => $paymentType,
                'midtrans_transaction_id' => $transactionId
            ]);
        } else if ($transactionStatus == 'cancel' || $transactionStatus == 'deny' || $transactionStatus == 'expire') {
            $booking->update(['status' => 'failed']);
        }

        return response()->json(['message' => 'Status berhasil diupdate!']);
    }
}
