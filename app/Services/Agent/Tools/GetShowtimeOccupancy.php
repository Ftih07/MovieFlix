<?php

namespace App\Services\Agent\Tools;

use App\Services\Agent\AgentContext;
use App\Services\Agent\PromoName;
use App\Services\Agent\ShowtimeOccupancy;
use App\Services\Agent\TextGuard;
use Illuminate\Support\Collection;

class GetShowtimeOccupancy implements AgentTool
{
    /** LLM hanya menyebut kelompok, jadi beberapa contoh cukup. Daftarnya dikirim ulang di setiap putaran, jadi panjangnya menentukan pemakaian token. */
    private const MAX_LISTED = 12;

    public function name(): string
    {
        return 'get_showtime_occupancy';
    }

    public function description(): string
    {
        return 'Baca jadwal sepi di periode run, dikelompokkan menurut besar diskonnya (A, B, C). Periode dan diskon sudah ditentukan server.';
    }

    public function parameters(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [];
    }

    public function handle(array $arguments, AgentContext $context): array
    {
        $report = $context->report();
        $targeted = $report->alreadyTargeted()->count();
        $filter = $context->run->showtimeFilter();
        $groups = $report->groups()->map(fn (Collection $shows, string $group) => array_filter([
            'group' => $group,
            'discount_percent' => $shows->first()->discountPercent,
            'showtime_count' => $shows->count(),
            // Ringkasnya dihitung server, supaya LLM tidak menghitung sendiri
            'average_baseline_percent' => TextGuard::averageBaseline($shows),
            'start_times' => $shows->map(fn (ShowtimeOccupancy $show) => $show->startsAt->format('H:i'))->unique()->sort()->values()->all(),
            'time_of_day' => PromoName::timeOfDay($shows->map(fn (ShowtimeOccupancy $show) => $show->startsAt->format('H:i'))),
            'showtimes' => $shows->take(self::MAX_LISTED)->map($this->describe(...))->all(),
            'showtimes_not_listed' => max(0, $shows->count() - self::MAX_LISTED),
        ], fn ($value) => $value !== 0))->values()->all();

        return array_filter([
            'filter' => $filter->describe() ?: null,
            'filter_not_found' => $filter->unmatched ?: null,
            'showtimes_in_period' => $report->showtimes->count(),
            'needs_promo' => $report->needsPromo()->count(),
            'average_baseline_percent' => $groups === [] ? null : TextGuard::averageBaseline($report->needsPromo()),
            'already_targeted' => $targeted,
            'insufficient_history' => $report->insufficient()->count(),
            'groups' => $groups,
            // Hanya fakta; perintah di sini bisa disalin LLM ke ringkasan untuk admin
            'note' => match (true) {
                $groups !== [] => null,
                $report->showtimes->isEmpty() && ! $filter->isEmpty() => 'Tidak ada jadwal di periode ini yang sesuai batasan di instruksi admin.',
                $report->showtimes->isEmpty() => 'Belum ada jadwal tayang di periode ini.',
                $targeted > 0 => "Tidak ada jadwal lain yang perlu promo, karena {$targeted} jadwal sepi sudah punya promo atau usulan yang menunggu keputusan admin.",
                default => 'Tidak ada jadwal yang perlu promo di periode ini.',
            },
        ], fn ($value) => $value !== null);
    }

    /** @return array<string, mixed> */
    private function describe(ShowtimeOccupancy $show): array
    {
        return [
            'movie' => $show->movie,
            'studio' => $show->studio,
            'starts_at' => $show->startsAt->locale('id')->isoFormat('dddd, D MMM YYYY HH:mm'),
            'baseline_percent' => $show->baseline,
            'occupancy_percent' => $show->occupancy,
        ];
    }
}
