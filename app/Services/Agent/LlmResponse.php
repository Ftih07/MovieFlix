<?php

namespace App\Services\Agent;

/** Satu jawaban dari /chat/completions: teks, atau permintaan menjalankan tool. */
final readonly class LlmResponse
{
    /**
     * @param  array<string, mixed>  $message  Pesan asisten apa adanya, untuk dikirim balik di permintaan berikutnya
     * @param  array<int, LlmToolCall>  $toolCalls
     */
    private function __construct(
        public array $message,
        public array $toolCalls,
        public int $promptTokens,
        public int $completionTokens,
    ) {}

    /** @throws LlmException */
    public static function fromJson(string $json): self
    {
        // Dibaca sebagai objek, bukan array, supaya {} di field yang tidak dikenal tidak berubah menjadi []
        $body = json_decode($json);
        $message = is_object($body) && is_array($body->choices ?? null) ? ($body->choices[0]->message ?? null) : null;

        if (! is_object($message)) {
            throw LlmException::invalidResponse('Respons LLM tidak berisi pesan asisten.');
        }

        $calls = $message->tool_calls ?? [];

        if (! is_array($calls)) {
            throw LlmException::invalidResponse('Daftar tool call dari LLM tidak bisa dibaca.');
        }

        $response = new self(
            (array) $message,
            array_map(self::toolCall(...), $calls),
            (int) ($body->usage->prompt_tokens ?? 0),
            (int) ($body->usage->completion_tokens ?? 0),
        );

        if ($response->toolCalls === [] && $response->text() === '') {
            throw LlmException::invalidResponse('LLM mengirim jawaban kosong.');
        }

        return $response;
    }

    public function text(): string
    {
        $content = $this->message['content'] ?? null;

        return is_string($content) ? trim($content) : '';
    }

    private static function toolCall(mixed $call): LlmToolCall
    {
        $id = $call->id ?? null;
        $name = $call->function->name ?? null;

        // Tanpa keduanya, hasil tool tidak bisa dikirim balik ke LLM
        if (! is_string($id) || ! is_string($name) || $name === '') {
            throw LlmException::invalidResponse('Tool call dari LLM tidak punya id atau nama.');
        }

        return new LlmToolCall($id, $name, LlmToolCall::decodeArguments($call->function->arguments ?? ''));
    }
}
