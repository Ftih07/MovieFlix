<?php

namespace App\Services\Agent\Tools;

use App\Models\AgentProposal;
use App\Models\Movie;
use App\Models\Product;
use App\Services\Agent\AgentContext;
use App\Services\Agent\PromoName;
use App\Services\Agent\ShowtimeOccupancy;
use App\Services\Agent\TextGuard;
use Illuminate\Support\Collection;

/**
 * Mencatat usulan promo untuk satu kelompok jadwal. Promonya sendiri tidak dibuat di sini.
 *
 * LLM hanya menentukan kelompok, nama, dan alasan; semua angka dan jadwalnya dari server.
 */
class ProposePromo implements AgentTool
{
    private const VALID_HOURS = 48;

    public function name(): string
    {
        return 'propose_promo';
    }

    public function description(): string
    {
        return 'Usulkan promo untuk satu kelompok jadwal sepi. Panggil satu kali per kelompok. Jadwal, diskon, kuota, dan masa berlaku diisi server. Usulan belum berlaku sebelum disetujui admin.';
    }

    public function parameters(): array
    {
        return [
            'group' => [
                'type' => 'string',
                'enum' => ['A', 'B', 'C'],
                'description' => 'Kelompok dari hasil get_showtime_occupancy.',
            ],
            'name' => [
                'type' => 'string',
                'description' => 'Nama promo yang dibaca penonton, Bahasa Indonesia, 2 sampai 5 kata. Buat menarik, berbeda untuk setiap kelompok, dan sesuai tema dari admin bila ada. Kata waktu hanya boleh dipakai bila time_of_day kelompok itu cuma berisi kata tersebut. Jangan menyebut judul film, hari, atau nama produk, karena promonya berlaku untuk semua jadwal di kelompok itu.',
                'maxLength' => 100,
            ],
            'reason' => [
                'type' => 'string',
                'description' => 'Alasan untuk admin, 1 atau 2 kalimat. Tulis dengan kalimat biasa, misalnya: Rata-rata kursi terisi hanya X% pada jam Y. X dari average_baseline_percent dan Y dari start_times kelompok ini; jangan menulis nama kolomnya. Jangan mengarang angka lain.',
                'maxLength' => 500,
            ],
        ];
    }

    public function rules(): array
    {
        return [
            'group' => ['bail', 'required', 'string', 'in:A,B,C'],
            'name' => ['bail', 'required', 'string', 'max:100'],
            'reason' => ['bail', 'required', 'string', 'max:500'],
        ];
    }

    public function handle(array $arguments, AgentContext $context): array
    {
        if (! $context->hasCompleted('get_showtime_occupancy') || ! $context->hasCompleted('get_active_promos')) {
            throw new ToolRejected('Panggil get_showtime_occupancy dan get_active_promos lebih dulu.');
        }

        $group = $arguments['group'];
        $groups = $context->report()->groups();
        $shows = $groups->get($group);

        if ($groups->isEmpty()) {
            throw new ToolRejected('Tidak ada jadwal yang perlu promo. Tulis ringkasan tanpa mengusulkan apa pun.');
        }

        if ($shows === null) {
            throw new ToolRejected("Kelompok {$group} tidak punya jadwal yang perlu promo. Yang ada: {$groups->keys()->join(', ')}.");
        }

        if (in_array($group, $context->proposedGroups(), true)) {
            throw new ToolRejected("Kelompok {$group} sudah diusulkan di run ini.");
        }

        $discount = $shows->first()->discountPercent;
        $evidence = $shows->map->toEvidence();
        $average = TextGuard::averageBaseline($shows);
        $name = trim($arguments['name']);
        $reason = trim($arguments['reason']);

        $nameProblem = $this->nameProblem($name, $discount, $evidence, $context);
        $reasonProblem = TextGuard::reasonProblem($reason, [$discount, $average]);

        if (($nameProblem !== null || $reasonProblem !== null) && $context->mayRewrite($group)) {
            throw new ToolRejected(implode(' ', array_filter([
                $nameProblem !== null ? "{$nameProblem} Pakai nama lain tanpa judul film, hari, jam, dan produk, dengan diskon {$discount}%." : null,
                $reasonProblem !== null ? "Alasannya keliru. {$reasonProblem} Rata-rata kursi terisi kelompok {$group} adalah {$average}%." : null,
            ])));
        }

        // Ditolak dua kali: pakai teks dari server, supaya putaran run tidak habis hanya untuk nama dan alasan
        $name = $nameProblem === null ? $name : "Nonton Hemat {$discount}%";
        $times = $shows->map(fn (ShowtimeOccupancy $show) => $show->startsAt->format('H:i'))->unique()->sort()->join(', ', ' dan ');
        $reason = $reasonProblem === null ? $reason : "Rata-rata kursi terisi {$average}% pada jam {$times}.";

        $maxDiscount = intdiv($discount * $shows->max('price') * config('agent.max_discount_tickets'), 100);
        $quota = min($shows->sum(fn (ShowtimeOccupancy $show) => $show->capacity - $show->sold), config('agent.max_quota'));

        // max_discount nol dibaca PromoService sebagai tanpa batas
        if ($maxDiscount < 1 || $quota < 1) {
            throw new ToolRejected("Promo untuk kelompok {$group} tidak bisa dibuat karena batas potongan atau kuotanya nol.");
        }

        $context->addProposal([
            'type' => AgentProposal::TYPE_PROMO,
            'payload' => [
                'group' => $group,
                'name' => $name,
                'code' => null,
                'discount_type' => 'percentage',
                'discount_value' => $discount,
                'max_discount' => $maxDiscount,
                'quota' => $quota,
                'end_date' => $shows->max('startsAt')->toDateTimeString(),
                'showtime_ids' => $shows->pluck('id')->all(),
            ],
            'evidence' => ['showtimes' => $evidence->all()],
            'reason' => TextGuard::decimalComma($reason),
            'expires_at' => now()->addHours(self::VALID_HOURS)->min($shows->min('startsAt')),
        ]);

        return [
            'status' => 'menunggu persetujuan admin',
            'group' => $group,
            'name' => $name,
            'discount_percent' => $discount,
            'showtime_count' => $shows->count(),
            'quota' => $quota,
            'groups_left' => $groups->keys()->diff($context->proposedGroups())->values()->all(),
        ];
    }

    /** Nama promo dibaca penonton, jadi tidak boleh menjanjikan yang tidak sesuai. */
    private function nameProblem(string $name, int $discount, Collection $evidence, AgentContext $context): ?string
    {
        if (Collection::make(TextGuard::percents($name))->contains(fn (float $percent) => $percent !== (float) $discount)) {
            return "Nama promo menyebut diskon yang salah. Diskonnya {$discount}%.";
        }

        $used = array_column(array_column($context->proposals(), 'payload'), 'name');

        if (in_array(mb_strtolower($name), array_map(mb_strtolower(...), $used), true)) {
            return 'Nama itu sudah dipakai untuk kelompok lain.';
        }

        return PromoName::problem($name, $evidence, Movie::orderBy('id')->pluck('title')->all(), Product::orderBy('id')->pluck('name')->all());
    }
}
