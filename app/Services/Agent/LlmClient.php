<?php

namespace App\Services\Agent;

/** Satu-satunya pintu ke LLM. Test memakai Tests\Support\FakeLlmClient. */
interface LlmClient
{
    /**
     * @param  array<int, array<string, mixed>>  $messages  Pesan asisten sebelumnya dikirim balik utuh dari LlmResponse::$message
     * @param  array<int, array<string, mixed>>  $tools  Daftar tool dalam format OpenAI
     * @param  int|null  $maxSeconds  Sisa waktu run; dipakai bila lebih kecil dari LLM_TIMEOUT
     *
     * @throws LlmException
     */
    public function chat(array $messages, array $tools, ?int $maxSeconds = null): LlmResponse;
}
