<?php

namespace App\Services\Agent\Tools;

use App\Services\Agent\AgentContext;
use Illuminate\Support\Facades\DB;

class GetTopSnacks implements AgentTool
{
    private const DAYS = 28;

    private const DEFAULT_LIMIT = 5;

    public function name(): string
    {
        return 'get_top_snacks';
    }

    public function description(): string
    {
        return 'Baca makanan dan minuman terlaris 28 hari terakhir, sebagai bahan nama dan alasan promo.';
    }

    public function parameters(): array
    {
        return ['limit' => [
            'type' => 'integer',
            'description' => 'Jumlah produk, 1 sampai 10. Bawaannya 5.',
            'minimum' => 1,
            'maximum' => 10,
        ]];
    }

    public function rules(): array
    {
        return ['limit' => ['integer', 'between:1,10']];
    }

    public function handle(array $arguments, AgentContext $context): array
    {
        // created_at baris ini adalah waktu snack dibeli, termasuk snack yang dibeli menyusul
        $snacks = DB::table('booking_products')
            ->join('bookings', 'bookings.id', '=', 'booking_products.booking_id')
            ->join('products', 'products.id', '=', 'booking_products.product_id')
            ->join('product_categories', 'product_categories.id', '=', 'products.product_category_id')
            ->where('bookings.status', 'paid')
            ->where('booking_products.created_at', '>=', now()->subDays(self::DAYS))
            ->groupBy('products.id', 'products.name', 'product_categories.name')
            ->selectRaw('products.name, product_categories.name as category, sum(booking_products.quantity) as sold')
            ->orderByDesc('sold')->orderBy('products.name')
            ->limit((int) ($arguments['limit'] ?? self::DEFAULT_LIMIT))
            ->get();

        return [
            'days' => self::DAYS,
            'snacks' => $snacks->map(fn (object $snack) => [
                'name' => $snack->name,
                'category' => $snack->category,
                'sold' => (int) $snack->sold,
            ])->all(),
        ];
    }
}
