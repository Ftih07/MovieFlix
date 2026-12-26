<?php

namespace App\Services\Agent;

use App\Models\Movie;
use App\Models\Studio;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Membaca batasan film, studio (nama atau tipenya), dan hari dari instruksi admin.
 *
 * LLM yang memahami kalimatnya. Server memeriksa dua arah: batasan yang tidak ada di instruksi ditolak,
 * dan nama atau hari yang disebut di instruksi tidak boleh terlewat.
 */
final class InstructionFilter
{
    public const NAME = 'set_filter';

    private const FIELDS = ['movies', 'studios', 'days'];

    private const MAX_VALUES = 10;

    private const NUMBERS = ['satu' => '1', 'dua' => '2', 'tiga' => '3', 'empat' => '4', 'lima' => '5', 'enam' => '6', 'tujuh' => '7', 'delapan' => '8', 'sembilan' => '9', 'sepuluh' => '10'];

    /** Kata pengantar nama atau tipe studio. */
    private const STUDIO_WORDS = ['studio', 'tipe', 'bertipe', 'jenis', 'kelas'];

    /** Tipe yang juga lazim dipakai untuk harga: "harga reguler" bukan permintaan studio Reguler. */
    private const PRICE_WORDS = ['reguler', 'regular', 'standar', 'standard'];

    /** Kata yang tidak menunjuk film, studio, atau hari tertentu. */
    private const GENERIC = ['semua', 'seluruh', 'setiap', 'film', ...self::STUDIO_WORDS, 'jadwal', 'hari', 'bioskop', 'sering', 'sepi', 'kosong', 'ramai', 'yang', 'apa', 'saja', 'mana', 'lain', 'lainnya', 'sisanya', 'ini', 'itu', 'depan'];

    /** Kata di instruksi dan jawaban yang mencakupnya. "Minggu depan" berarti pekan, bukan hari. */
    private const DAY_WORDS = [
        'senin' => 'senin', 'selasa' => 'selasa', 'rabu' => 'rabu', 'kamis' => 'kamis', 'jumat|jum at' => 'jumat', 'sabtu' => 'sabtu',
        'hari minggu|minggu(?! (?:depan|ini|lalu|kemarin|besok|pertama|kedua|ketiga|terakhir))' => 'minggu',
        'hari kerja|weekday|weekdays' => 'hari_kerja',
        'akhir pekan|weekend|weekends' => 'akhir_pekan',
    ];

    private readonly string $text;

    /** LLM menyebut film atau studio yang memang tertulis di instruksi. */
    private bool $foundName = false;

    /** @var array<string, mixed> Isi jawaban terakhir dari LLM, tanpa kolom kosong */
    private array $answer = [];

    /**
     * @param  array<int, string>  $movies
     * @param  array<int, string>  $studios
     * @param  array<string, array<int, string>>  $types  Tipe studio dan nama studionya
     */
    public function __construct(private readonly string $instruction, private readonly array $movies, private readonly array $studios, private readonly array $types = [])
    {
        $this->text = self::normalize($instruction);
    }

    public static function fromDatabase(string $instruction): self
    {
        $studios = Studio::orderBy('id')->get(['name', 'type']);

        return new self($instruction, Movie::orderBy('id')->pluck('title')->all(), $studios->pluck('name')->all(),
            $studios->groupBy('type')->map(fn (Collection $group) => $group->pluck('name')->all())->all());
    }

    /** @return array<int, array<string, string>> */
    public function messages(): array
    {
        return [
            ['role' => 'system', 'content' => <<<'PROMPT'
            Anda membaca instruksi admin bioskop. Jangan mengerjakan instruksinya, hanya catat batasannya lewat tool set_filter.

            Batasan berarti admin menyebut film, studio, tipe studio, atau hari tertentu. Salin nama film, studio, dan tipe studio persis seperti di instruksi, dan jangan menambah nama lain.
            - only_...: yang harus dikerjakan.
            - except_...: yang tidak boleh ikut, misalnya setelah kata "kecuali", "selain", atau "jangan".
            - Isi [] untuk yang tidak disebut. "Minggu depan" adalah periode, bukan hari.

            Contoh:
            - "Isi jadwal sepi minggu depan" => semuanya []
            - "Isi jadwal sepi film Laut Biru di akhir pekan" => only_movies ["Laut Biru"], only_days ["akhir_pekan"]
            - "Isi studio tipe Beludru yang sepi" => only_studios ["Beludru"]
            - "Buat promo Senin sampai Rabu, kecuali Studio 5" => only_days ["senin", "selasa", "rabu"], except_studios ["Studio 5"]
            PROMPT],
            ['role' => 'user', 'content' => $this->instruction],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function definitions(): array
    {
        $properties = [];

        foreach (['only' => 'Hanya', 'except' => 'Kecuali'] as $mode => $label) {
            $properties["{$mode}_movies"] = ['type' => 'array', 'items' => ['type' => 'string'], 'description' => "{$label} film ini."];
            $properties["{$mode}_studios"] = ['type' => 'array', 'items' => ['type' => 'string'], 'description' => "{$label} studio dengan nama atau tipe ini."];
            $properties["{$mode}_days"] = ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_keys(ShowtimeFilter::DAYS)], 'description' => "{$label} hari ini."];
        }

        return [[
            'type' => 'function',
            'function' => [
                'name' => self::NAME,
                'description' => 'Catat batasan film, studio, dan hari dari instruksi admin.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => $properties,
                    'required' => array_keys($properties),
                    'additionalProperties' => false,
                ],
            ],
        ]];
    }

    /** Dikirim sekali bila jawaban pertama ditolak. Tanpa jawaban lamanya, LLM kecil memperbaiki satu kolom lalu melupakan yang lain. */
    public function reminder(string $problem): string
    {
        $answer = $this->answer === [] ? '' : 'Jawaban Anda tadi: '.json_encode($this->answer, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE).'. ';

        return "[Pesan sistem] {$answer}{$problem} Panggil ".self::NAME.' sekali lagi dengan semua batasan yang sesuai instruksi admin.';
    }

    /** Apakah instruksinya jelas menyebut film, studio, atau hari, sehingga batasannya tidak boleh diabaikan. */
    public function mentionsAny(): bool
    {
        return $this->foundName || $this->mentionedDays() !== [] || $this->mentionedStudios() !== [] || $this->mentionedTypes() !== [] || $this->mentionedNames($this->movies) !== [];
    }

    /** @return ShowtimeFilter|string Penjelasan masalahnya untuk LLM bila jawabannya tidak bisa dipakai */
    public function read(LlmResponse $response): ShowtimeFilter|string
    {
        $call = $response->toolCalls[0] ?? null;
        $this->answer = [];

        if ($call?->name !== self::NAME || $call->arguments === null) {
            return 'Jawaban terakhir tidak bisa dibaca.';
        }

        $this->answer = array_filter($call->arguments);
        $lists = ['only' => [], 'except' => []];
        $unmatched = [];
        $said = [];
        $named = ['only' => [], 'except' => []];

        foreach (['only', 'except'] as $mode) {
            foreach (self::FIELDS as $field) {
                $values = $this->values($call->arguments["{$mode}_{$field}"] ?? [], $field);

                if ($values === null) {
                    return "Kolom {$mode}_{$field} harus berupa daftar teks.";
                }

                if ($values === []) {
                    continue;
                }

                foreach ($values as $value) {
                    $found = $field === 'days' ? $this->findDay($value) : $this->findNames($value, $field);

                    if (is_string($found)) {
                        return $found;
                    }

                    [$target, $names, $byType] = $found + [2 => false];
                    $said[$target][] = self::normalize($value);
                    $lists[$mode][$target] = array_values(array_unique([...$lists[$mode][$target] ?? [], ...$names]));

                    if (! $byType) {
                        $named[$mode] = [...$named[$mode], ...$names];
                    }

                    if ($names === []) {
                        $unmatched[] = Str::limit(preg_replace('/^film\s+/i', '', $value), 100);
                    }
                }
            }
        }

        $filter = new ShowtimeFilter($lists['only'], array_filter($lists['except']), array_values(array_unique($unmatched)));

        // "Studio Reguler kecuali Studio 1" bukan pertentangan, karena Studio 1 hanya ikut lewat tipenya
        return $this->problem($filter, $said['studios'] ?? [], array_diff($named['except'], $named['only'])) ?? $filter;
    }

    /** @return array<int, string>|null null bila bukan daftar teks */
    private function values(mixed $values, string $field): ?array
    {
        // Model kecil kadang mengirim satu teks atau null, bukan daftar
        $values = is_string($values) || $values === null ? array_filter([$values]) : $values;

        if (! is_array($values) || count($values) > self::MAX_VALUES || ! collect($values)->every(fn ($value) => is_string($value))) {
            return null;
        }

        return collect($values)->map(fn (string $value) => trim($value))
            ->reject(fn (string $value) => array_diff(self::words(self::normalize($value)), self::GENERIC) === [])
            // LLM kadang mencatat periode sebagai hari, termasuk "minggu depan" sebagai hari Minggu
            ->reject(fn (string $value) => $field === 'days' && in_array(self::normalize($value), ['besok', 'lusa'], true))
            ->reject(fn (string $value) => $field === 'days' && str_starts_with(self::normalize($value), 'minggu')
                && str_contains($this->text, 'minggu') && ! in_array('minggu', $this->mentionedDays(), true))
            // "Jadwal reguler" kadang dicatat juga sebagai hari kerja, dan "harga reguler" sebagai studio
            ->reject(fn (string $value) => $field === 'days' && self::normalize($value) === 'hari kerja' && $this->mentionedDays() === []
                && array_intersect(self::words($this->text), self::PRICE_WORDS) !== [] && ! str_contains($this->text, 'hari reg'))
            ->reject(fn (string $value) => $field === 'studios' && preg_match('/^(?:harga|tiket|promo|diskon)(?!\S)/', self::normalize($value)) === 1)
            ->values()->all();
    }

    /** @return array{string, array<int, string>}|string */
    private function findDay(string $value): array|string
    {
        $day = str_replace(' ', '_', self::normalize($value));

        return isset(ShowtimeFilter::DAYS[$day])
            ? ['days', [$day]]
            : "Hari \"{$value}\" tidak dikenal. Pilihannya: ".implode(', ', array_keys(ShowtimeFilter::DAYS)).'.';
    }

    /** @return array{0: string, 1: array<int, string>, 2?: bool}|string Kolom, nama di data (kosong bila tidak ada), dan apakah dibaca dari tipe studio */
    private function findNames(string $value, string $field): array|string
    {
        $wanted = self::normalize($value);

        if (array_diff(self::words($wanted), ['film', ...self::STUDIO_WORDS], self::words($this->text)) !== []) {
            return "\"{$value}\" tidak ada di instruksi admin.";
        }

        $this->foundName = true;
        $other = $field === 'movies' ? 'studios' : 'movies';

        // LLM kadang menulis film di kolom studio, misalnya "Lantai Tujuh Belas"
        foreach ([$field, $other] as $target) {
            if ($target === 'studios' && ($names = $this->matchTypes($wanted)) !== []) {
                return [$target, $names, true];
            }

            if (($names = $this->match($wanted, $target)) !== []) {
                return [$target, $names];
            }
        }

        $typo = collect($this->types)->first(fn (array $studios, string $type) => self::isTypo(self::bareType($wanted), self::bareType($type)));

        return $typo === null ? [$field, []] : ['studios', $typo, true];
    }

    /** @return array<int, string> Semua studio dari tipe yang disebut; kosong bila yang dimaksud nama studio */
    private function matchTypes(string $wanted): array
    {
        if (in_array($wanted, array_map(self::normalize(...), $this->studios), true)) {
            return [];
        }

        $text = ' '.self::bareType($wanted).' ';
        $types = collect($this->types)->filter(fn (array $studios, string $type) => str_contains($text, ' '.self::bareType($type).' '));
        // "Reguler 1" menyebut lebih dari tipenya, jadi tidak boleh melebar ke semua studio Reguler
        $rest = array_diff(self::words($text), ['dan', 'atau'], self::GENERIC, ...$types->keys()->map(fn (string $type) => self::words(self::bareType($type))));

        return $rest === [] ? $types->flatten()->all() : [];
    }

    /** @return array<int, string> */
    private function match(string $wanted, string $field): array
    {
        $words = array_diff(self::words($wanted), ['film', ...self::STUDIO_WORDS]);
        $wanted = trim(preg_replace('/^film /', '', $wanted));
        $names = Collection::make($field === 'movies' ? $this->movies : $this->studios)
            ->mapWithKeys(fn (string $name) => [$name => self::normalize($name)]);

        foreach ([
            fn (string $name) => $name === $wanted,
            fn (string $name) => str_contains(" {$wanted} ", " {$name} ") || array_diff($words, self::words($name)) === [],
            fn (string $name) => self::isTypo($wanted, $name),
        ] as $matches) {
            if (($found = $names->filter($matches))->isNotEmpty()) {
                return $found->keys()->all();
            }
        }

        return [];
    }

    /**
     * @param  array<int, string>  $studios  Nama studio dari LLM, sudah dinormalkan
     * @param  array<int, string>  $exceptions  Nama yang boleh ada di only dan except sekaligus
     */
    private function problem(ShowtimeFilter $filter, array $studios, array $exceptions): ?string
    {
        foreach (array_intersect_key($filter->only, $filter->except) as $field => $values) {
            if ($both = array_diff(array_intersect($values, $filter->except[$field]), $exceptions)) {
                return '"'.implode(', ', $both).'" tidak boleh ada di only dan except sekaligus.';
            }
        }

        $movies = [...$filter->only['movies'] ?? [], ...$filter->except['movies'] ?? []];
        $days = [...$filter->only['days'] ?? [], ...$filter->except['days'] ?? []];
        $mentionedDays = $this->mentionedDays();
        $chosen = [...$filter->only['studios'] ?? [], ...$filter->except['studios'] ?? []];

        if ($days !== [] && $mentionedDays === []) {
            return 'Instruksi admin tidak menyebut hari tertentu.';
        }

        $extra = array_diff(ShowtimeFilter::dayNumbers($days), ShowtimeFilter::dayNumbers($mentionedDays));

        // "Senin sampai Rabu" mencakup Selasa walaupun tidak ditulis
        if ($extra !== [] && preg_match('/(?<!\S)(?:sampai|hingga|sd|s d)(?!\S)|\p{L} ?[-–] ?\p{L}/u', $this->text.' '.mb_strtolower($this->instruction)) !== 1) {
            return 'Ada hari di jawaban yang tidak disebut di instruksi admin.';
        }

        $missed = [
            ...array_diff($this->mentionedNames($this->movies), $movies),
            ...array_filter($this->mentionedStudios(), fn (string $studio) => ! collect($studios)->contains(
                fn (string $value) => in_array(Str::after($studio, 'studio '), self::words($value), true),
            )),
            ...array_keys(array_filter($this->mentionedTypes(), fn (array $names) => array_intersect($names, $chosen) === [])),
            ...array_filter($mentionedDays, fn (string $day) => array_diff(ShowtimeFilter::DAYS[$day], ShowtimeFilter::dayNumbers($days)) !== []),
        ];

        return $missed === [] ? null : 'Instruksi admin menyebut "'.implode('", "', $missed).'", tetapi belum ada di jawaban.';
    }

    /**
     * @param  array<int, string>  $names
     * @return array<int, string> Nama yang ditulis lengkap di instruksi
     */
    private function mentionedNames(array $names): array
    {
        return array_values(array_filter($names, fn (string $name) => str_contains(" {$this->text} ", ' '.self::normalize($name).' ')));
    }

    /** @return array<int, string> Misalnya "studio 2", walaupun studionya tidak ada */
    private function mentionedStudios(): array
    {
        preg_match_all('/(?<!\S)studio \d+(?!\S)/', $this->text, $matches);

        return array_values(array_unique($matches[0]));
    }

    /** @return array<string, array<int, string>> Tipe yang disebut di instruksi, di luar nama film dan studio yang memuatnya */
    private function mentionedTypes(): array
    {
        $names = Collection::make([...$this->movies, ...$this->studios])->map(self::normalize(...));

        return Collection::make($this->types)->mapWithKeys(fn (array $studios, string $type) => [self::bareType($type) => $studios])
            ->filter(function (array $studios, string $type) use ($names): bool {
                $containing = $names->filter(fn (string $name) => self::bareType($name) !== $type)->map(fn (string $name) => " {$name} ")->all();
                $price = in_array($type, self::PRICE_WORDS, true) ? '(?<!harga )(?<!tiket )(?<!promo )(?<!diskon )' : '';

                return $type !== '' && preg_match("/(?<!\S){$price}".preg_quote($type, '/').'(?!\S)/', str_replace($containing, '  ', " {$this->text} ")) === 1;
            })->all();
    }

    /** @return array<int, string> */
    private function mentionedDays(): array
    {
        return array_values(array_filter(self::DAY_WORDS, fn (string $words) => preg_match("/(?<!\S)(?:{$words})(?!\S)/", $this->text) === 1, ARRAY_FILTER_USE_KEY));
    }

    /** Angka harus sama, supaya "studio 4" tidak dianggap salah ketik dari "studio 1". */
    private static function isTypo(string $wanted, string $name): bool
    {
        return strlen($wanted) >= 5
            && preg_replace('/\D/', '', $wanted) === preg_replace('/\D/', '', $name)
            && levenshtein($wanted, $name) <= max(1, intdiv(strlen($name), 6));
    }

    /** Tanpa kata pengantar, supaya "tipe Premiere" sama dengan "Premiere". */
    private static function bareType(string $type): string
    {
        return implode(' ', array_diff(self::words(self::normalize($type)), self::STUDIO_WORDS));
    }

    private static function normalize(string $text): string
    {
        $words = self::words(trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text))));

        return implode(' ', array_map(fn (string $word) => self::NUMBERS[$word] ?? $word, $words));
    }

    /** @return array<int, string> */
    private static function words(string $text): array
    {
        return preg_split('/ +/', $text, -1, PREG_SPLIT_NO_EMPTY);
    }
}
