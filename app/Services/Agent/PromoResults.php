<?php

namespace App\Services\Agent;

use App\Models\AgentProposal;
use App\Models\Booking;
use App\Models\Showtime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Menghitung hasil promo dari usulan yang sudah disetujui. Tidak memakai LLM dan tidak menulis apa pun.
 *
 * Model Promo sengaja tidak dimuat, karena menulis is_active setiap kali dibaca.
 */
class PromoResults
{
    public function __construct(private OccupancyService $occupancy) {}

    /** @return Collection<int, PromoResult> Promo yang terakhir disetujui lebih dulu */
    public function latest(int $limit = 5): Collection
    {
        $proposals = AgentProposal::where('type', AgentProposal::TYPE_PROMO)
            ->where('status', AgentProposal::EXECUTED)
            ->latest('decided_at')->latest('id')
            ->limit($limit)->get()->toBase();

        if ($proposals->isEmpty()) {
            return $proposals;
        }

        $ids = $proposals->flatMap(fn (AgentProposal $proposal) => array_column($proposal->evidence['showtimes'], 'id'))->unique();
        $showtimes = Showtime::with('studio')->findMany($ids)->keyBy('id');
        $sold = $this->occupancy->soldTickets($ids);
        $recent = Booking::paid()->whereIn('showtime_id', $ids)
            ->where('created_at', '>=', $proposals->min('decided_at'))
            ->withCount('tickets')->get();
        $promoOrders = Booking::paid()->whereIn('promo_id', $proposals->pluck('result_id')->filter())
            ->withCount('tickets')->get()->groupBy('promo_id');

        return $proposals->map(function (AgentProposal $proposal) use ($showtimes, $sold, $recent, $promoOrders) {
            $evidence = collect($proposal->evidence['showtimes']);
            $shows = $evidence
                ->filter(fn (array $item) => $this->isSameSlot($item, $showtimes->get($item['id'])))
                ->map(fn (array $item) => $this->show($item, $showtimes->get($item['id']), $sold->get($item['id'], 0)))
                ->values();
            $orders = $promoOrders->get($proposal->result_id, collect());

            return new PromoResult(
                proposal: $proposal,
                shows: $shows,
                unusable: $evidence->count() - $shows->count(),
                soldSinceApproval: (int) $recent->whereIn('showtime_id', $shows->pluck('id'))
                    ->filter(fn (Booking $booking) => $booking->created_at->gte($proposal->decided_at))
                    ->sum('tickets_count'),
                promoOrders: $orders->count(),
                promoTickets: (int) $orders->sum('tickets_count'),
                discountGiven: (int) $orders->sum('discount_amount'),
            );
        });
    }

    /** Rata-rata 28 hari di usulan hanya berlaku untuk studio dan jam mulai yang sama. */
    private function isSameSlot(array $item, ?Showtime $showtime): bool
    {
        return $showtime !== null
            && $showtime->studio->name === $item['studio']
            && $this->occupancy->startsAt($showtime)->equalTo(CarbonImmutable::parse($item['starts_at']));
    }

    /** @return array<string, mixed> Bentuknya dijelaskan di PromoResult */
    private function show(array $item, Showtime $showtime, int $sold): array
    {
        return [
            'id' => $item['id'],
            'movie' => $item['movie'],
            'studio' => $item['studio'],
            'starts_at' => $item['starts_at'],
            'capacity' => $showtime->studio->capacity,
            'sold' => $sold,
            'occupancy' => $this->occupancy->percent($sold, $showtime->studio->capacity),
            'baseline' => (float) $item['baseline'],
            'played' => $this->occupancy->startsAt($showtime)->lte(now()),
        ];
    }
}
