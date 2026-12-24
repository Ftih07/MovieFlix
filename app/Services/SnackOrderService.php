<?php

namespace App\Services;

use App\Models\BookingProduct;
use App\Models\Product;
use Illuminate\Support\Collection;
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
}
