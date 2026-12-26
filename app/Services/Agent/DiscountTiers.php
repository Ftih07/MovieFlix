<?php

namespace App\Services\Agent;

use InvalidArgumentException;

/** Kelompok diskon A, B, dan C dari AGENT_DISCOUNT_TIERS, dengan format batas:diskon. */
final readonly class DiscountTiers
{
    /** Berlaku walaupun config berisi angka yang lebih besar. */
    public const MAX_DISCOUNT_PERCENT = 30;

    private const GROUPS = ['A', 'B', 'C'];

    /** @param array<string, array{limit: int, discount: int}> $tiers */
    private function __construct(private array $tiers, private int $maxDiscountPercent) {}

    /** @throws InvalidArgumentException bila pengaturannya salah; tidak ada nilai pengganti */
    public static function fromConfig(): self
    {
        $maxDiscount = config('agent.max_discount_percent');

        if ($maxDiscount < 1) {
            throw new InvalidArgumentException('AGENT_MAX_DISCOUNT_PERCENT harus minimal 1.');
        }

        $pairs = explode(',', config('agent.discount_tiers'));

        if (count($pairs) > count(self::GROUPS)) {
            throw self::invalid('isinya maksimal 3 pasangan');
        }

        $tiers = [];
        $previousLimit = 0;

        foreach ($pairs as $i => $pair) {
            if (! preg_match('/^(\d{1,3}):(\d{1,2})$/', trim($pair), $match)) {
                throw self::invalid('gunakan format batas:diskon, misalnya 10:30,20:20,30:10');
            }

            [$limit, $discount] = [(int) $match[1], (int) $match[2]];

            if ($limit <= $previousLimit || $limit > 100) {
                throw self::invalid('batas harus naik, dari 1 sampai 100');
            }

            if ($discount < 1 || $discount > self::MAX_DISCOUNT_PERCENT) {
                throw self::invalid('diskon harus 1 sampai '.self::MAX_DISCOUNT_PERCENT);
            }

            $tiers[self::GROUPS[$i]] = ['limit' => $limit, 'discount' => $discount];
            $previousLimit = $limit;
        }

        return new self($tiers, min($maxDiscount, self::MAX_DISCOUNT_PERCENT));
    }

    /** Okupansi mulai dari angka ini tidak dianggap sepi. */
    public function quietLimit(): int
    {
        return max(array_column($this->tiers, 'limit'));
    }

    /** null bila slotnya tidak sepi. */
    public function groupFor(float $baseline): ?string
    {
        foreach ($this->tiers as $group => $tier) {
            if ($baseline < $tier['limit']) {
                return $group;
            }
        }

        return null;
    }

    /** @param int $runLimit Isian "Diskon maksimal" dari admin */
    public function discountFor(string $group, int $runLimit): int
    {
        return min($this->tiers[$group]['discount'], $this->maxDiscountPercent, $runLimit);
    }

    /** Batas potongan per transaksi, setara AGENT_MAX_DISCOUNT_TICKETS tiket termahal. */
    public static function maxDiscount(int $percent, int $highestPrice): int
    {
        return intdiv($percent * $highestPrice * config('agent.max_discount_tickets'), 100);
    }

    private static function invalid(string $reason): InvalidArgumentException
    {
        return new InvalidArgumentException("AGENT_DISCOUNT_TIERS salah: {$reason}.");
    }
}
