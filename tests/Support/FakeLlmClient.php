<?php

namespace Tests\Support;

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
