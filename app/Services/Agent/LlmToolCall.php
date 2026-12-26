<?php

namespace App\Services\Agent;

/** Satu permintaan LLM untuk menjalankan tool. Isinya belum divalidasi. */
final readonly class LlmToolCall
{
    /** @param array<string, mixed>|null $arguments null bila bukan objek JSON yang utuh */
    public function __construct(
        public string $id,
        public string $name,
        public ?array $arguments,
    ) {}

    public static function decodeArguments(mixed $json): ?array
    {
        if (! is_string($json)) {
            return null;
        }

        // Sebagian model mengirim teks kosong untuk tool tanpa argumen
        $decoded = trim($json) === '' ? (object) [] : json_decode($json);

        return is_object($decoded) ? json_decode((string) json_encode($decoded), true) : null;
    }
}
