<?php

namespace App\Services\Agent\Tools;

use App\Models\AgentProposal;
use App\Services\Agent\AgentContext;
use App\Services\Agent\PromoName;
use App\Services\Agent\ShowtimeOccupancy;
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
                'description' => 'Nama promo yang dibaca penonton, Bahasa Indonesia, maksimal 100 karakter. Promonya berlaku untuk semua jadwal di kelompok itu, jadi jangan menyebut judul film, hari, atau nama makanan. Contoh: Nonton Hemat 20%.',
                'maxLength' => 100,
            ],
            'reason' => [
                'type' => 'string',
                'description' => 'Alasan untuk admin berdasarkan data yang sudah dibaca, maksimal 500 karakter.',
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
        $this->rejectOtherDiscount($arguments['name'], $discount);
        $evidence = $shows->map($this->evidence(...));
        $problem = PromoName::problem($arguments['name'], $evidence, $context->report()->showtimes->pluck('movie')->unique()->all());

        if ($problem !== null) {
            throw new ToolRejected("{$problem} Pakai nama tanpa judul film dan hari, misalnya: Nonton Hemat {$discount}%.");
        }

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
                'name' => trim($arguments['name']),
                'code' => null,
                'discount_type' => 'percentage',
                'discount_value' => $discount,
                'max_discount' => $maxDiscount,
                'quota' => $quota,
                'end_date' => $shows->max('startsAt')->toDateTimeString(),
                'showtime_ids' => $shows->pluck('id')->all(),
            ],
            'evidence' => ['showtimes' => $evidence->all()],
            'reason' => trim($arguments['reason']),
            'expires_at' => now()->addHours(self::VALID_HOURS)->min($shows->min('startsAt')),
        ]);

        return [
            'status' => 'menunggu persetujuan admin',
            'group' => $group,
            'discount_percent' => $discount,
            'showtime_count' => $shows->count(),
            'quota' => $quota,
            'groups_left' => $groups->keys()->diff($context->proposedGroups())->values()->all(),
        ];
    }

    /** Nama promo dibaca penonton, jadi tidak boleh menjanjikan diskon lain. */
    private function rejectOtherDiscount(string $name, int $discount): void
    {
        preg_match_all('/(\d+(?:[.,]\d+)?)\s*(?:%|persen)/iu', $name, $matches);

        if (Collection::make($matches[1])->contains(fn (string $percent) => (float) strtr($percent, ',', '.') !== (float) $discount)) {
            throw new ToolRejected("Nama promo menyebut diskon yang salah. Diskonnya {$discount}%.");
        }
    }

    /** @return array<string, mixed> Angka yang dilihat admin dan diperiksa lagi saat disetujui */
    private function evidence(ShowtimeOccupancy $show): array
    {
        return [
            'id' => $show->id,
            'movie' => $show->movie,
            'studio' => $show->studio,
            'starts_at' => $show->startsAt->toDateTimeString(),
            'price' => $show->price,
            'capacity' => $show->capacity,
            'sold' => $show->sold,
            'occupancy' => $show->occupancy,
            'baseline' => $show->baseline,
            'history_count' => $show->historyCount,
        ];
    }
}
