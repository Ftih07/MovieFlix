<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingProduct;
use App\Models\Product;
use App\Models\SnackOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Satu-satunya tempat untuk membaca pesanan snack dari browser.
 * Browser hanya menentukan produk dan jumlahnya; harga selalu diambil dari tabel products.
 */
class SnackOrderService
{
    /** Batas jumlah untuk satu produk dalam satu transaksi. */
    public const MAX_QUANTITY = 20;

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(bool $required = false): array
    {
        return [
            'snacks' => [$required ? 'required' : 'nullable', 'array', 'max:50'],
            'snacks.*.id' => ['required', 'integer', 'distinct'],
            'snacks.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'snacks.required' => 'Pilih minimal 1 menu F&B.',
            'snacks.max' => 'Jenis F&B yang dipilih terlalu banyak.',
            'snacks.*.id.*' => 'Pilihan F&B tidak valid. Muat ulang halaman lalu coba lagi.',
            'snacks.*.quantity.max' => 'Maksimal '.self::MAX_QUANTITY.' item untuk setiap menu F&B.',
            'snacks.*.quantity.*' => 'Jumlah F&B tidak valid.',
        ];
    }

    /**
     * Ubah pesanan yang sudah lolos rules() menjadi baris pesanan dengan harga dari server.
     *
     * @param  array<int, array<string, mixed>>|null  $snacks
     * @return Collection<int, array{product_id: int, quantity: int, price: int}>
     */
    public function resolve(?array $snacks): Collection
    {
        $snacks = collect($snacks ?? []);
        $prices = Product::whereIn('id', $snacks->pluck('id'))->pluck('price', 'id');

        return $snacks->values()->map(function (array $snack) use ($prices) {
            $productId = (int) $snack['id'];

            if (! $prices->has($productId)) {
                throw ValidationException::withMessages([
                    'snacks' => 'Ada menu F&B yang sudah tidak tersedia. Muat ulang halaman lalu coba lagi.',
                ]);
            }

            return [
                'product_id' => $productId,
                'quantity' => (int) $snack['quantity'],
                'price' => (int) $prices[$productId],
            ];
        });
    }

    /**
     * @param  Collection<int, array{product_id: int, quantity: int, price: int}>  $lines
     */
    public function total(Collection $lines): int
    {
        return (int) $lines->sum(fn (array $line) => $line['price'] * $line['quantity']);
    }

    /**
     * @param  Collection<int, array{product_id: int, quantity: int, price: int}>  $lines
     */
    public function store(int $bookingId, Collection $lines): void
    {
        foreach ($lines as $line) {
            BookingProduct::create([...$line, 'booking_id' => $bookingId, 'status' => 'unclaimed']);
        }
    }

    /**
     * Catat pesanan snack menyusul. Snack belum masuk ke tiket sampai pembayarannya lunas.
     *
     * @param  Collection<int, array{product_id: int, quantity: int, price: int}>  $lines
     */
    public function createPending(Booking $booking, Collection $lines): SnackOrder
    {
        return $booking->snackOrders()->create([
            'order_code' => SnackOrder::CODE_PREFIX.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
            'items' => $lines->all(),
            'total_amount' => $this->total($lines),
            'status' => 'pending',
        ]);
    }

    /**
     * Terapkan status transaksi yang diambil server langsung dari Midtrans.
     * Aman dipanggil berulang: snack hanya ditambahkan sekali.
     */
    public function applyPaymentStatus(SnackOrder $order, object $payment): SnackOrder
    {
        return DB::transaction(function () use ($order, $payment) {
            $order = SnackOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status === 'paid' || ($payment->order_id ?? null) !== $order->order_code) {
                return $order;
            }

            $status = $payment->transaction_status ?? null;

            if (BookingPaymentService::isSuccessful($payment)) {
                return $this->markPaid($order, $payment);
            }

            // "deny" tidak dianggap gagal, karena pembeli masih bisa mencoba lagi di popup yang sama.
            if (in_array($status, ['cancel', 'expire'], true)) {
                $order->update(['status' => 'failed']);
            }

            return $order;
        });
    }

    private function markPaid(SnackOrder $order, object $payment): SnackOrder
    {
        if ((int) round((float) ($payment->gross_amount ?? 0)) !== $order->total_amount) {
            Log::warning('Nominal pembayaran snack tidak cocok.', ['order_code' => $order->order_code]);

            return $order;
        }

        $lines = collect($order->items);
        $available = $lines->whereIn('product_id', Product::whereIn('id', $lines->pluck('product_id'))->pluck('id'));

        if ($available->count() !== $lines->count()) {
            Log::warning('Ada produk yang terhapus dari pesanan snack lunas.', ['order_code' => $order->order_code]);
        }

        $this->store($order->booking_id, $available);

        // Total booking ikut naik supaya riwayat pengeluarannya akurat
        $booking = Booking::whereKey($order->booking_id)->lockForUpdate()->firstOrFail();
        $booking->increment('total_amount', $order->total_amount);
        $booking->increment('subtotal_amount', $order->total_amount);

        if ($booking->status !== 'paid') {
            Log::error('Pembayaran snack masuk setelah tiketnya dibatalkan. Kembalikan uangnya.', ['order_code' => $order->order_code]);
        }

        $order->update([
            'status' => 'paid',
            'payment_type' => $payment->payment_type ?? null,
            'midtrans_transaction_id' => $payment->transaction_id ?? null,
            'paid_at' => now(),
        ]);

        return $order;
    }
}
