<?php

namespace Tests\Support;

use App\Services\Agent\InstructionCheck;
use App\Services\Agent\InstructionFilter;
use App\Services\Agent\LlmClient;
use App\Services\Agent\LlmResponse;
use Closure;
use LogicException;
use Throwable;

/**
 * LLM palsu untuk test: memutar respons yang sudah ditulis, tanpa jaringan.
 *
 * Ada di tests/ supaya tidak bisa dimuat di server produksi.
 */
class FakeLlmClient implements LlmClient
{
    /** @var array<int, array{messages: array<int, array<string, mixed>>, tools: array<int, array<string, mixed>>, maxSeconds: int|null}> */
    public array $requests = [];

    /**
     * Pertanyaan InstructionCheck; tidak ikut dihitung di $requests.
     *
     * @var array<int, array{messages: array<int, array<string, mixed>>, tools: array<int, array<string, mixed>>, maxSeconds: int|null}>
     */
    public array $checks = [];

    /**
     * Jawaban untuk InstructionCheck per nama tool-nya. Yang kosong tidak membatasi run,
     * supaya naskah test cukup berisi pekerjaannya. Daftar diputar berurutan.
     *
     * @var array<string, LlmResponse|Throwable|array<int, LlmResponse|Throwable>>
     */
    public array $checkAnswers = [];

    /**
     * Pertanyaan InstructionFilter; juga tidak dihitung di $requests.
     *
     * @var array<int, array{messages: array<int, array<string, mixed>>, tools: array<int, array<string, mixed>>, maxSeconds: int|null}>
     */
    public array $filters = [];

    /** @var array<int, LlmResponse|Throwable> Jawaban InstructionFilter berurutan; sesudahnya berarti tanpa batasan */
    public array $filterAnswers = [];

    /** @var array<int, LlmResponse|Throwable|Closure> */
    private array $script;

    /**
     * Isi dengan LlmException untuk meniru LLM yang mati, atau closure yang mengembalikan respons
     * untuk melakukan sesuatu saat LLM dipanggil, misalnya memajukan waktu.
     */
    public function __construct(LlmResponse|Throwable|Closure ...$script)
    {
        $this->script = array_values($script);
    }

    public function chat(array $messages, array $tools, ?int $maxSeconds = null): LlmResponse
    {
        if (($tools[0]['function']['name'] ?? '') === InstructionFilter::NAME) {
            $this->filters[] = ['messages' => $messages, 'tools' => $tools, 'maxSeconds' => $maxSeconds];
            $answer = array_shift($this->filterAnswers) ?? self::filter();

            return $answer instanceof Throwable ? throw $answer : $answer;
        }

        if (InstructionCheck::tryFrom($tools[0]['function']['name'] ?? '') !== null) {
            $this->checks[] = ['messages' => $messages, 'tools' => $tools, 'maxSeconds' => $maxSeconds];

            $check = InstructionCheck::from($tools[0]['function']['name']);
            $answer = $this->checkAnswers[$check->value] ?? null;

            if (is_array($answer)) {
                $answer = array_shift($this->checkAnswers[$check->value]);
            }

            return $answer instanceof Throwable
                ? throw $answer
                : $answer ?? self::unrestricted($check);
        }

        $this->requests[] = ['messages' => $messages, 'tools' => $tools, 'maxSeconds' => $maxSeconds];

        // Bukan LlmException, supaya kode agen tidak menganggapnya gangguan LLM biasa
        $next = array_shift($this->script)
            ?? throw new LogicException('FakeLlmClient dipanggil '.count($this->requests).' kali, melebihi respons yang disiapkan test.');

        if ($next instanceof Closure) {
            $next = $next();
        }

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }

    /** Jawaban yang tidak membatasi run; tanpa token, supaya test cukup menghitung naskahnya. */
    private static function unrestricted(InstructionCheck $check): LlmResponse
    {
        $schema = $check->definitions()[0]['function']['parameters']['properties'];
        $arguments = json_encode([key($schema) => current($schema)['enum'][0]]);

        return LlmResponse::fromJson((string) json_encode(['choices' => [['message' => [
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => [['id' => 'call_cek', 'type' => 'function', 'function' => ['name' => $check->value, 'arguments' => $arguments]]],
        ]]]]));
    }

    /**
     * Jawaban InstructionFilter tanpa token, dengan kolom kosong untuk yang tidak disebut.
     *
     * @param  array<string, mixed>  $fields
     */
    public static function filter(array $fields = []): LlmResponse
    {
        $empty = array_fill_keys(['only_movies', 'only_studios', 'only_days', 'except_movies', 'except_studios', 'except_days'], []);

        return LlmResponse::fromJson((string) json_encode(['choices' => [['message' => [
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => [['id' => 'call_batasan', 'type' => 'function', 'function' => ['name' => InstructionFilter::NAME, 'arguments' => json_encode($fields + $empty)]]],
        ]]]]));
    }

    /** Jumlah respons yang belum terpakai. */
    public function remaining(): int
    {
        return count($this->script);
    }

    public static function text(string $content): LlmResponse
    {
        return self::response(['role' => 'assistant', 'content' => $content]);
    }

    /** @param array<string, mixed> $arguments */
    public static function toolCall(string $name, array $arguments = []): LlmResponse
    {
        return self::toolCalls([$name, $arguments]);
    }

    /** Tool call dengan argumen mentah, untuk meniru JSON yang rusak. */
    public static function rawToolCall(string $name, string $arguments): LlmResponse
    {
        return self::response(['role' => 'assistant', 'content' => null, 'tool_calls' => [
            ['id' => 'call_mentah', 'type' => 'function', 'function' => ['name' => $name, 'arguments' => $arguments]],
        ]]);
    }

    /**
     * Beberapa tool dalam satu respons.
     *
     * @param  array{0: string, 1?: array<string, mixed>}  ...$calls
     */
    public static function toolCalls(array ...$calls): LlmResponse
    {
        static $id = 0;

        return self::response([
            'role' => 'assistant',
            'content' => null,
            'tool_calls' => array_map(function (array $call) use (&$id) {
                return [
                    'id' => 'call_uji_'.++$id,
                    'type' => 'function',
                    'function' => ['name' => $call[0], 'arguments' => json_encode((object) ($call[1] ?? []))],
                ];
            }, array_values($calls)),
        ]);
    }

    /**
     * Lewat pembaca yang sama dengan respons sungguhan.
     *
     * @param  array<string, mixed>  $message
     */
    private static function response(array $message): LlmResponse
    {
        return LlmResponse::fromJson((string) json_encode([
            'choices' => [['message' => $message]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20],
        ]));
    }
}
