<?php

namespace App\Services\Agent;

use Illuminate\Support\Collection;

/** Batasan film, studio, dan hari dari instruksi admin, dengan nama yang sudah dicocokkan ke data. Tipe studio sudah menjadi nama studionya. */
final readonly class ShowtimeFilter
{
    /** Nomor hari ISO. Jenis harinya sama dengan slot di OccupancyService. */
    public const DAYS = [
        'senin' => [1], 'selasa' => [2], 'rabu' => [3], 'kamis' => [4], 'jumat' => [5], 'sabtu' => [6], 'minggu' => [7],
        'hari_kerja' => [1, 2, 3, 4],
        'akhir_pekan' => [5, 6, 7],
    ];

    /**
     * Kunci yang ada tetapi kosong berarti diminta namun tidak ditemukan, jadi tidak ada jadwal yang cocok.
     *
     * @param  array{movies?: array<int, string>, studios?: array<int, string>, days?: array<int, string>}  $only
     * @param  array{movies?: array<int, string>, studios?: array<int, string>, days?: array<int, string>}  $except
     * @param  array<int, string>  $unmatched  Nama dari instruksi yang tidak ada di data
     */
    public function __construct(public array $only = [], public array $except = [], public array $unmatched = []) {}

    /** @param array<string, mixed>|null $data Dari toArray() */
    public static function fromArray(?array $data): self
    {
        return new self($data['only'] ?? [], $data['except'] ?? [], $data['unmatched'] ?? []);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['only' => $this->only, 'except' => $this->except, 'unmatched' => $this->unmatched];
    }

    public function isEmpty(): bool
    {
        return $this->only === [] && $this->except === [] && $this->unmatched === [];
    }

    public function matches(ShowtimeOccupancy $show): bool
    {
        $listed = fn (array $values, string $field) => match ($field) {
            'movies' => in_array($show->movie, $values, true),
            'studios' => in_array($show->studio, $values, true),
            'days' => in_array($show->startsAt->dayOfWeekIso, self::dayNumbers($values), true),
        };

        return collect($this->only)->every($listed) && ! collect($this->except)->contains($listed);
    }

    /** Untuk admin dan LLM; kosong bila tidak ada batasan. */
    public function describe(): string
    {
        return collect(['hanya' => $this->only, 'kecuali' => $this->except])
            ->flatMap(fn (array $fields, string $word) => collect($fields)->filter()->map(
                fn (array $values, string $field) => trim("{$word} ".($field === 'movies' ? 'film ' : '').self::join($values, $field)),
            )->values())
            ->join('; ');
    }

    /**
     * @param  array<int, string>  $days
     * @return array<int, int>
     */
    public static function dayNumbers(array $days): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (string $day) => self::DAYS[$day], array_values($days)))));
    }

    /** @param array<int, string> $values */
    private static function join(array $values, string $field): string
    {
        return Collection::make($values)->map(fn (string $value) => match (true) {
            $field !== 'days' => $value,
            $value === 'hari_kerja' => 'hari kerja (Senin-Kamis)',
            $value === 'akhir_pekan' => 'akhir pekan (Jumat-Minggu)',
            default => ucfirst($value),
        })->join(', ', ' dan ');
    }
}
