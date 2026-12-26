<?php

namespace App\Models;

use App\Models\Concerns\GuardsDeletion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Template denah kursi buatan admin, bisa dipakai beberapa studio.
 *
 * @property array<int, string> $map Satu teks per baris, dari yang paling dekat layar; "1" kursi dan "0" lorong
 */
class SeatLayout extends Model
{
    use GuardsDeletion;

    /** Satu huruf per baris: A sampai Z. */
    public const MAX_ROWS = 26;

    public const MAX_COLUMNS = 20;

    protected $fillable = ['name', 'map'];

    protected $casts = ['map' => 'array'];

    public function studios(): HasMany
    {
        return $this->hasMany(Studio::class);
    }

    /** @return array<int, array<int, string|null>> Lihat label() */
    public function rows(): array
    {
        return self::label($this->map);
    }

    /**
     * Beri kode setiap kursi. Lorong tidak memakan nomor, dan baris tanpa kursi tidak memakan huruf.
     * Penomoran yang sama ditulis lagi di resources/views/filament/forms/seat-map.blade.php untuk pratinjaunya.
     *
     * @param  array<int, string>  $map
     * @return array<int, array<int, string|null>> null berarti lorong
     */
    public static function label(array $map): array
    {
        $letter = 'A';

        return array_map(function (string $line) use (&$letter): array {
            $row = $letter;
            $number = 0;
            $seats = array_map(function (string $cell) use ($row, &$number): ?string {
                return $cell === '1' ? $row.++$number : null;
            }, str_split($line));

            if ($number > 0) {
                $letter++;
            }

            return $seats;
        }, $map);
    }

    /** @return string|null Alasan denahnya ditolak */
    public static function problem(mixed $map): ?string
    {
        if (! is_array($map) || ! array_is_list($map) || $map === [] || count($map) > self::MAX_ROWS) {
            return 'Denah harus punya 1 sampai '.self::MAX_ROWS.' baris.';
        }

        foreach ($map as $line) {
            if (! is_string($line) || preg_match('/^[01]{1,'.self::MAX_COLUMNS.'}$/D', $line) !== 1 || strlen($line) !== strlen($map[0])) {
                return 'Setiap baris harus sama panjang, paling banyak '.self::MAX_COLUMNS.' kolom.';
            }
        }

        return str_contains(implode('', $map), '1') ? null : 'Denah harus punya minimal 1 kursi.';
    }

    public function deletionProblem(): ?string
    {
        return $this->studios()->exists()
            ? 'Template ini masih dipakai studio, jadi tidak bisa dihapus.'
            : null;
    }

    protected static function booted(): void
    {
        static::saved(fn (SeatLayout $layout) => $layout->studios()->update(['capacity' => substr_count(implode('', $layout->map), '1')]));
    }
}
