<?php

namespace App\Services\Agent;

use App\Models\AgentProposal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Isi usulan setelah diubah admin. Diskon, kuota, dan jadwal hanya bisa dikurangi; batas potongan dan
 * masa berlakunya dihitung ulang dari jadwal yang tersisa. Tidak menulis apa pun.
 */
final class ProposalEdit
{
    /**
     * @param  array<string, mixed>  $input  name, discount_value, quota, dan showtime_ids dari formulir
     * @return array<string, mixed> Payload lengkap; sama persis dengan aslinya bila tidak ada yang diubah
     *
     * @throws ProposalEditRefused
     */
    public static function apply(AgentProposal $proposal, array $input): array
    {
        $payload = $proposal->payload;
        $name = trim((string) ($input['name'] ?? ''));
        $discount = self::integer($input['discount_value'] ?? null);
        $quota = self::integer($input['quota'] ?? null);
        $ids = self::ids($input['showtime_ids'] ?? []);
        $targets = self::targets($proposal, $ids);
        $discountLimit = self::discountLimit($proposal);
        $errors = [];

        if ($targets->isEmpty()) {
            $errors['showtime_ids'] = 'Pilih minimal satu jadwal.';
        } elseif (array_diff($ids, $payload['showtime_ids']) !== []) {
            $errors['showtime_ids'] = 'Hanya jadwal dari usulan ini yang bisa dipilih.';
        }

        if ($discount === null || $discount < 1 || $discount > $discountLimit) {
            $errors['discount_value'] = "Isi dengan bilangan bulat 1 sampai {$discountLimit}.";
        }

        if ($targets->isNotEmpty() && ($quota === null || $quota < 1 || $quota > self::quotaLimit($proposal, $ids))) {
            $errors['quota'] = 'Isi dengan bilangan bulat 1 sampai '.self::quotaLimit($proposal, $ids).'.';
        }

        $nameProblem = match (true) {
            $name === '' => 'Isi nama promonya.',
            mb_strlen($name) > 100 => 'Nama promo maksimal 100 karakter.',
            $errors !== [] => null,
            default => PromoName::mismatch($name, $discount, $targets),
        };

        if ($nameProblem !== null) {
            $errors['name'] = $nameProblem;
        }

        if ($errors !== []) {
            throw new ProposalEditRefused($errors);
        }

        $maxDiscount = self::maxDiscount($proposal, $ids, $discount);

        // Nol dibaca PromoService sebagai tanpa batas
        if ($maxDiscount < 1) {
            throw new ProposalEditRefused(['discount_value' => 'Batas potongannya menjadi nol. Pakai diskon yang lebih besar.']);
        }

        return array_replace($payload, [
            'name' => $name,
            'discount_value' => $discount,
            'max_discount' => $maxDiscount,
            'quota' => $quota,
            'end_date' => $targets->max('starts_at'),
            'showtime_ids' => array_values(array_intersect($payload['showtime_ids'], $ids)),
        ]);
    }

    public static function discountLimit(AgentProposal $proposal): int
    {
        try {
            $allowed = DiscountTiers::fromConfig()->discountFor($proposal->payload['group'], $proposal->run->max_discount_percent);
        } catch (InvalidArgumentException) {
            // Pengaturan yang salah dijelaskan ProposalExecutor
            return $proposal->payload['discount_value'];
        }

        return min($proposal->payload['discount_value'], $allowed);
    }

    /** @param array<int, mixed> $ids Jadwal yang dipilih */
    public static function quotaLimit(AgentProposal $proposal, array $ids): int
    {
        return min($proposal->payload['quota'], self::targets($proposal, $ids)->sum(fn (array $target) => $target['capacity'] - $target['sold']));
    }

    /** @param array<int, mixed> $ids Jadwal yang dipilih */
    public static function maxDiscount(AgentProposal $proposal, array $ids, int $discount): int
    {
        return min($proposal->payload['max_discount'], DiscountTiers::maxDiscount($discount, (int) self::targets($proposal, $ids)->max('price')));
    }

    /** @return array<int, string> Beda antara usulan AI dan isi yang disetujui, untuk dibaca admin */
    public static function changes(AgentProposal $proposal): array
    {
        $before = $proposal->payload;
        $after = $proposal->approvedPayload();
        $rupiah = fn (int $amount) => 'Rp'.number_format($amount, 0, ',', '.');
        $removed = self::targets($proposal, array_diff($before['showtime_ids'], $after['showtime_ids']));

        return array_values(array_filter([
            $before['name'] !== $after['name'] ? "Nama: {$before['name']} menjadi {$after['name']}" : null,
            $before['discount_value'] !== $after['discount_value'] ? "Diskon: {$before['discount_value']}% menjadi {$after['discount_value']}%" : null,
            $before['max_discount'] !== $after['max_discount'] ? "Batas potongan: {$rupiah($before['max_discount'])} menjadi {$rupiah($after['max_discount'])}" : null,
            $before['quota'] !== $after['quota'] ? "Kuota: {$before['quota']} menjadi {$after['quota']} transaksi" : null,
            $removed->isNotEmpty() ? "{$removed->count()} jadwal dilepas: {$removed->map(self::label(...))->join('; ')}" : null,
        ]));
    }

    /** @param array<string, mixed> $target Satu baris dari bukti usulan */
    public static function label(array $target): string
    {
        return $target['movie'].', '.CarbonImmutable::parse($target['starts_at'])->locale('id')->isoFormat('dddd D MMM HH:mm');
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function targets(AgentProposal $proposal, array $ids): Collection
    {
        return collect($proposal->evidence['showtimes'])->whereIn('id', self::ids($ids))->values();
    }

    /** @return array<int, int> Kotak centang di browser mengirim ID sebagai teks */
    private static function ids(mixed $ids): array
    {
        return array_values(array_unique(array_map(fn (mixed $id) => self::integer($id) ?? 0, (array) $ids)));
    }

    private static function integer(mixed $value): ?int
    {
        return filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
    }
}
