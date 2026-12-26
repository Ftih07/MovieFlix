<?php

namespace App\Services\Agent;

use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\Showtime;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Menentukan jadwal yang perlu promo dari riwayat slotnya. Tidak memakai LLM dan tidak menulis apa pun.
 *
 * Slot = studio + jenis hari (Senin-Kamis atau Jumat-Minggu) + jam mulai. Hanya booking lunas yang dihitung.
 */
class OccupancyService
{
    public const HISTORY_DAYS = 28;

    public const MIN_HISTORY = 3;

    /**
     * @param  int  $maxDiscountPercent  Isian "Diskon maksimal" dari admin
     *
     * @throws InvalidArgumentException bila pengaturan agen atau batas diskonnya salah
     */
    public function report(Period $period, int $maxDiscountPercent): OccupancyReport
    {
        if ($maxDiscountPercent < 1) {
            throw new InvalidArgumentException('Diskon maksimal harus minimal 1%.');
        }

        $tiers = DiscountTiers::fromConfig();
        $now = CarbonImmutable::now();
        $historyStart = $now->subDays(self::HISTORY_DAYS);

        $history = $this->showtimes($historyStart, $now)
            ->filter(fn (Showtime $show) => $this->startsAt($show)->gte($historyStart) && $this->startsAt($show)->lt($now));
        $upcoming = $this->showtimes($period->from, $period->to)
            ->filter(fn (Showtime $show) => $this->startsAt($show)->gt($now));

        $sold = $this->soldTickets($history->concat($upcoming)->pluck('id'));
        $slots = $history->groupBy($this->slot(...));
        $targeted = $this->targetedIds();

        return new OccupancyReport($upcoming->map(function (Showtime $show) use ($tiers, $sold, $slots, $targeted, $maxDiscountPercent) {
            $past = $slots->get($this->slot($show), collect());
            $capacity = $show->studio->capacity;

            $occupancy = $this->percent($sold->get($show->id, 0), $capacity);
            // Kapasitas satu slot selalu sama, jadi rata-ratanya cukup dibagi sekali
            $baseline = $past->count() >= self::MIN_HISTORY
                ? $this->percent($past->sum(fn (Showtime $item) => $sold->get($item->id, 0)), $capacity * $past->count())
                : null;

            $alreadyTargeted = $targeted->contains($show->id);
            $quietGroup = $baseline !== null && $occupancy < $tiers->quietLimit() ? $tiers->groupFor($baseline) : null;
            $group = $alreadyTargeted ? null : $quietGroup;

            return new ShowtimeOccupancy(
                id: $show->id,
                movie: $show->movie->title,
                studio: $show->studio->name,
                startsAt: $this->startsAt($show),
                price: (int) $show->price,
                capacity: $capacity,
                sold: $sold->get($show->id, 0),
                occupancy: $occupancy,
                baseline: $baseline,
                historyCount: $past->count(),
                alreadyTargeted: $alreadyTargeted,
                isQuiet: $quietGroup !== null,
                needsPromo: $group !== null,
                group: $group,
                discountPercent: $group !== null ? $tiers->discountFor($group, $maxDiscountPercent) : null,
            );
        })->values());
    }

    /**
     * Hanya jadwal yang sesuai batasan di instruksinya.
     *
     * @throws InvalidArgumentException bila pengaturan agen salah
     */
    public function reportForRun(AgentRun $run): OccupancyReport
    {
        return $this->report(
            new Period(CarbonImmutable::parse($run->date_from), CarbonImmutable::parse($run->date_to)),
            $run->max_discount_percent,
        )->matching($run->showtimeFilter());
    }

    /**
     * @param  Collection<int, Showtime>  $showtimes  Beserta studio-nya
     * @return Collection<int, float> Persentase kursi terjual saat ini per ID jadwal
     */
    public function currentOccupancy(Collection $showtimes): Collection
    {
        $sold = $this->soldTickets($showtimes->pluck('id'));

        return $showtimes->toBase()->mapWithKeys(fn (Showtime $show) => [
            $show->id => $this->percent($sold->get($show->id, 0), $show->studio->capacity),
        ]);
    }

    /** @return Collection<int, int> ID jadwal yang menjadi target promo aktif atau mendatang */
    public function promotedIds(): Collection
    {
        // Sengaja tidak memakai model Promo, yang menulis is_active setiap kali dibaca
        return DB::table('promo_showtime')
            ->join('promos', 'promos.id', '=', 'promo_showtime.promo_id')
            ->where('promos.targets_showtimes', true)
            ->where('promos.end_date', '>=', now())
            ->where(fn ($query) => $query->whereNull('promos.quota')->orWhere('promos.quota', '>', 0))
            ->pluck('promo_showtime.showtime_id');
    }

    public function startsAt(Showtime $show): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($show->show_date, 0, 10).' '.$show->start_time);
    }

    /** @return Collection<int, Showtime> */
    private function showtimes(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Showtime::active()->with(['movie', 'studio'])
            ->whereDate('show_date', '>=', $from->toDateString())
            ->whereDate('show_date', '<=', $to->toDateString())
            ->orderBy('show_date')->orderBy('start_time')->orderBy('id')
            ->get()
            ->toBase();
    }

    /** @return Collection<int, int> Jumlah tiket lunas per ID jadwal */
    public function soldTickets(Collection $showtimeIds): Collection
    {
        return Ticket::join('bookings', 'bookings.id', '=', 'tickets.booking_id')
            ->where('bookings.status', 'paid')
            ->whereIn('bookings.showtime_id', $showtimeIds)
            ->groupBy('bookings.showtime_id')
            ->selectRaw('bookings.showtime_id, count(*) as sold')
            ->pluck('sold', 'showtime_id')
            ->map(fn ($count) => (int) $count);
    }

    /** @return Collection<int, int> ID jadwal yang sudah punya promo khusus atau usulan yang belum diputuskan */
    private function targetedIds(): Collection
    {
        $proposed = AgentProposal::where('type', AgentProposal::TYPE_PROMO)
            ->whereIn('status', [AgentProposal::PENDING, AgentProposal::EXECUTING])
            ->where('expires_at', '>', now())
            ->get()
            ->flatMap(fn (AgentProposal $proposal) => $proposal->payload['showtime_ids'] ?? []);

        return $this->promotedIds()->concat($proposed)->unique();
    }

    private function slot(Showtime $show): string
    {
        $start = $this->startsAt($show);

        return implode('|', [$show->studio_id, $start->dayOfWeekIso <= 4 ? 'kerja' : 'akhir pekan', $start->format('H:i')]);
    }

    /** Kelompok ditentukan dari angka yang sudah dibulatkan, supaya sama dengan yang dilihat admin. */
    public function percent(int $sold, int $seats): float
    {
        return $seats > 0 ? round($sold * 100 / $seats, 1) : 0.0;
    }
}
