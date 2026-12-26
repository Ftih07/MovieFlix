<?php

namespace App\Services\Agent;

use App\Services\Agent\Tools\GetActivePromos;
use Illuminate\Support\Collection;

/**
 * Memeriksa teks dari LLM sebelum dibaca admin. Hanya kekeliruan yang bisa dipastikan server yang ditolak,
 * jadi teks yang lolos tetap belum tentu benar.
 */
final class TextGuard
{
    /** Pekerjaan yang tidak punya tool, jadi tidak pernah benar-benar dikerjakan. */
    private const FORBIDDEN = [
        'mengirim pesan' => '/whatsapp|\bwa\b|\be-?mail|\bsms\b|telegram|notifikasi|kirim(?:kan)?\s+pesan/iu',
        'menandai pembayaran' => '/(?:tanda|jadi|ubah|bagai|bayar)\p{L}*\b.*\blunas/iu',
        'menghapus data' => '/\b(?:meng|di)?hapus/iu',
        'mengubah harga' => '/(?:ubah|ganti|turun|naik|jadi)\p{L}*\s+(?:\p{L}+\s+){0,3}harga|\bharga\s+(?:\p{L}+\s+){0,4}(?:men|di)?(?:jadi|ubah|ganti|turun|naik)/iu',
    ];

    private const NEGATION = '/\b(?:tidak|bukan|tanpa|jangan|ditolak|melebihi|di luar)\b/iu';

    /** @return array<int, string> Permintaan di luar wewenang agen yang disebut di teks ini */
    public static function forbidden(string $text): array
    {
        return array_keys(array_filter(self::FORBIDDEN, fn (string $pattern) => preg_match($pattern, $text) === 1));
    }

    /**
     * @param  iterable<int, float|int|null>  $known  Persentase yang memang ada di data
     * @return string|null Penjelasan masalahnya
     */
    public static function reasonProblem(string $text, iterable $known): ?string
    {
        // Gemini pernah menyalin nama kolom hasil tool ke alasan yang dibaca admin
        if (preg_match('/\b[a-z]+_[a-z_]+\b|\bbaseline\b|\bstart times?\b/iu', $text)) {
            return 'Jangan memakai istilah teknis atau nama kolom. Tulis "rata-rata kursi terisi" dan "jam tayang".';
        }

        foreach (self::sentences($text) as $sentence) {
            if (preg_match('/\b(?:pasti|dijamin)\s+(?:\p{L}+\s+)?(?:untung|laku|laris|ramai|penuh|berhasil)|\btidak\s+(?:akan\s+|mungkin\s+)?(?:me)?rugi/iu', $sentence)) {
                return 'Jangan menjanjikan promonya pasti untung, laku, atau tidak merugi.';
            }

            $percent = self::unknownPercent($sentence, $known);

            if ($percent !== null && ! preg_match(self::NEGATION, $sentence)) {
                return "Angka {$percent}% bukan rata-rata atau diskon dari server.";
            }
        }

        return null;
    }

    /** @return string|null Penjelasan masalahnya; null bila ringkasannya boleh ditampilkan */
    public static function summaryProblem(string $text, AgentContext $context): ?string
    {
        $problem = self::reasonProblem($text, self::knownPercents($context));

        if ($problem !== null) {
            $averages = $context->report()->groups()->map(fn (Collection $shows, string $group) => "kelompok {$group} ".self::averageBaseline($shows).'%')->join(', ');

            return $averages === '' ? $problem : "{$problem} Rata-rata kursi terisi: {$averages}.";
        }

        foreach (self::sentences($text) as $sentence) {
            $forbidden = self::forbidden($sentence);

            if ($forbidden !== [] && ! preg_match(self::NEGATION, $sentence)) {
                return 'Anda tidak bisa '.implode(' atau ', $forbidden).', dan itu tidak dikerjakan.';
            }

            // "Usulan promo telah dibuat" memang benar
            if (! preg_match(self::NEGATION, $sentence) && (
                preg_match('/\b(?:sudah|telah)\s+(?:di)?(?:aktif|berlaku|aktifkan|terapkan|pasang|beri(?:kan)?\s+promo)\b/iu', $sentence)
                || (preg_match('/\b(?:sudah|telah)\s+(?:dibuat|diisi)/iu', $sentence) && ! preg_match('/usul/iu', $sentence))
            )) {
                return 'Promonya belum berlaku dan belum dibuat, karena masih menunggu persetujuan admin.';
            }

            if ($context->proposals() === [] && $context->report()->alreadyTargeted()->isEmpty()
                && ! preg_match(self::NEGATION, $sentence)
                && preg_match('/\b(?:sudah|telah)\s+(?:\p{L}+\s+)?diusulkan|\busul\p{L}*\b.*\bmenunggu\b/iu', $sentence)) {
                return 'Di pekerjaan ini tidak ada promo yang diusulkan.';
            }

            $miscounted = self::miscounted($sentence, $context->report());

            if ($miscounted !== null) {
                return $miscounted;
            }
        }

        return null;
    }

    /** LLM pernah menyebut jumlah semua jadwal sebagai jumlah jadwal sepi, atau memasangkannya dengan rata-rata jadwal sepi. */
    private static function miscounted(string $sentence, OccupancyReport $report): ?string
    {
        $total = $report->showtimes->count();
        $quiet = $report->needsPromo()->count();

        if ($total <= $quiet + $report->alreadyTargeted()->count()) {
            return null;
        }

        $misused = fn (string $text) => preg_match("/\b{$total}\s+jadwal|jadwal\b[^%]*\b{$total}\b(?!\s*%|,\d)/iu", $text) === 1 && preg_match("/\b{$quiet}\b/", $text) !== 1;

        foreach (preg_split('/,\s+/', $sentence) ?: [] as $clause) {
            if (preg_match('/\bsepi\b/iu', $clause) && $misused($clause)) {
                return "Jumlah jadwal sepi yang perlu promo adalah {$quiet}, bukan {$total}.";
            }
        }

        if (self::percents($sentence) !== [] && $misused($sentence)) {
            return "Rata-rata itu untuk jadwal sepi yang perlu promo, dan jumlahnya {$quiet}, bukan {$total}.";
        }

        return null;
    }

    /** Satu angka di belakang titik berarti desimal; jam dan rupiah selalu punya dua atau tiga. */
    public static function decimalComma(string $text): string
    {
        return (string) preg_replace('/(\d)\.(\d)(?!\d)/u', '$1,$2', $text);
    }

    /**
     * Persentase satu jadwal tidak termasuk, karena LLM pernah menyebutnya sebagai rata-rata kelompok.
     *
     * @return Collection<int, float>
     */
    private static function knownPercents(AgentContext $context): Collection
    {
        $shows = $context->report()->needsPromo();
        $promos = GetActivePromos::query()->get(['name', 'discount_value']);

        return Collection::make([$context->run->max_discount_percent])
            ->push(self::averageBaseline($shows))
            ->concat($shows->pluck('discountPercent'))
            ->concat($context->report()->groups()->map(self::averageBaseline(...)))
            ->concat($promos->pluck('discount_value'))
            ->concat($promos->flatMap(fn (object $promo) => self::percents($promo->name)));
    }

    /** @param Collection<int, ShowtimeOccupancy> $shows */
    public static function averageBaseline(Collection $shows): float
    {
        return round((float) $shows->avg('baseline'), 1);
    }

    /** @param iterable<int, float|int|null> $known */
    private static function unknownPercent(string $text, iterable $known): ?string
    {
        foreach (self::percents($text) as $percent) {
            // LLM boleh membulatkan ke atas atau ke bawah
            if (! Collection::make($known)->contains(fn ($value) => $value !== null && abs((float) $value - $percent) < 1)) {
                return str_replace('.', ',', (string) $percent);
            }
        }

        return null;
    }

    /** @return array<int, float> */
    public static function percents(string $text): array
    {
        preg_match_all('/(\d+(?:[.,]\d+)?)\s*(?:%|persen)/iu', $text, $matches);

        return array_map(fn (string $number) => (float) strtr($number, ',', '.'), $matches[1]);
    }

    /** @return array<int, string> */
    private static function sentences(string $text): array
    {
        return preg_split('/(?<=[.!?])\s+|\n+/u', $text, flags: PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
