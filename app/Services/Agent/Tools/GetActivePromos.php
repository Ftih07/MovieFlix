<?php

namespace App\Services\Agent\Tools;

use App\Services\Agent\AgentContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GetActivePromos implements AgentTool
{
    private const MAX_LISTED = 20;

    public function name(): string
    {
        return 'get_active_promos';
    }

    public function description(): string
    {
        return 'Baca promo yang sedang aktif dan yang akan datang, beserta syarat dan sisa kuotanya. Panggil sebelum mengusulkan promo.';
    }

    public function parameters(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [];
    }

    /** Promo aktif dan mendatang yang kuotanya masih ada. */
    public static function query(): Builder
    {
        // Sengaja tidak memakai model Promo: event retrieved-nya menulis is_active setiap kali dibaca
        return DB::table('promos')
            ->where('end_date', '>=', now())
            ->where(fn ($query) => $query->whereNull('quota')->orWhere('quota', '>', 0));
    }

    public function handle(array $arguments, AgentContext $context): array
    {
        $query = self::query();

        $count = $query->count();
        $promos = $query->orderBy('start_date')->orderBy('id')->limit(self::MAX_LISTED)->get();
        $rules = DB::table('promo_rules')->whereIn('promo_id', $promos->pluck('id'))->orderBy('id')->get()->groupBy('promo_id');

        $targets = DB::table('promo_showtime')->whereIn('promo_id', $promos->pluck('id'))->pluck('promo_id')->countBy();

        return [
            'promo_count' => $count,
            'promos' => $promos->map(fn (object $promo) => [
                'id' => $promo->id,
                'name' => $promo->name,
                'code' => $promo->code,
                'discount_type' => $promo->discount_type,
                'discount_value' => (float) $promo->discount_value,
                'max_discount' => $promo->max_discount !== null ? (int) $promo->max_discount : null,
                'status' => Carbon::parse($promo->start_date)->isFuture() ? 'upcoming' : 'active',
                'starts_at' => Carbon::parse($promo->start_date)->format('Y-m-d H:i'),
                'ends_at' => Carbon::parse($promo->end_date)->format('Y-m-d H:i'),
                'quota_left' => $promo->quota,
                // Jumlah jadwal; get_showtime_occupancy sudah mengecualikan jadwalnya
                'target_showtimes' => $promo->targets_showtimes ? $targets->get($promo->id, 0) : 'all',
                'rules' => $rules->get($promo->id, collect())->pluck('rule_value', 'rule_type')->all(),
            ])->all(),
        ];
    }
}
