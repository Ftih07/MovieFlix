<?php

namespace App\Services\Agent;

use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Klien untuk penyedia dengan API /chat/completions gaya OpenAI, misalnya Ollama dan Gemini.
 *
 * Tidak mengulang permintaan yang gagal; itu keputusan AgentRunner, yang tahu sisa waktu run.
 */
class OpenAiCompatibleClient implements LlmClient
{
    private const CONNECT_TIMEOUT = 10;

    public function __construct(
        private readonly ?string $baseUrl,
        private readonly ?string $model,
        private readonly ?string $apiKey,
        private readonly ?string $reasoningEffort,
        private readonly int $timeout,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('agent.llm.base_url'),
            config('agent.llm.model'),
            config('agent.llm.api_key'),
            config('agent.llm.reasoning_effort'),
            config('agent.llm.timeout'),
        );
    }

    public function chat(array $messages, array $tools, ?int $maxSeconds = null): LlmResponse
    {
        foreach (['LLM_BASE_URL' => $this->baseUrl, 'LLM_MODEL' => $this->model] as $variable => $value) {
            if ($value === null) {
                throw LlmException::unavailable("{$variable} belum diisi.");
            }
        }

        // Paling sedikit 1 detik, karena 0 berarti tanpa batas
        $timeout = max(1, min($this->timeout, $maxSeconds ?? $this->timeout));

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(min(self::CONNECT_TIMEOUT, $timeout))
                ->acceptJson()
                ->when($this->apiKey, fn ($request) => $request->withToken($this->apiKey))
                ->withBody($this->body($messages, $tools))
                ->post($this->baseUrl.'/chat/completions');
        } catch (HttpClientException $e) {
            throw LlmException::unavailable('LLM tidak bisa dihubungi atau tidak menjawab tepat waktu.', $e);
        }

        if (! $response->successful()) {
            throw $this->failure($response);
        }

        return LlmResponse::fromJson($response->body());
    }

    /** Disusun sendiri supaya pesan asisten yang dikirim balik tidak berubah sedikit pun. */
    private function body(array $messages, array $tools): string
    {
        $body = ['model' => $this->model, 'messages' => $messages];

        if ($this->reasoningEffort !== null) {
            $body['reasoning_effort'] = $this->reasoningEffort;
        }

        if ($tools !== []) {
            $body['tools'] = $tools;
        }

        return json_encode($body, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
            | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function failure(Response $response): LlmException
    {
        // Gemini membungkus kesalahannya dalam daftar
        $details = $response->json('error.details') ?? $response->json('0.error.details') ?? [];
        $message = $this->failureMessage($response);

        // Jatah harian tidak kembali dengan menunggu sebentar
        if ($response->status() !== 429 || str_contains((string) json_encode($details), 'PerDay')) {
            return LlmException::unavailable($message);
        }

        $delay = collect(is_array($details) ? $details : [])->map(fn ($detail) => is_array($detail) ? ($detail['retryDelay'] ?? null) : null)->first(fn ($value) => is_string($value));
        $seconds = $delay !== null ? rtrim($delay, 's') : $response->header('Retry-After');

        return LlmException::rateLimited($message, is_numeric($seconds) ? (int) ceil((float) $seconds) : null);
    }

    private function failureMessage(Response $response): string
    {
        // Gemini membungkus kesalahannya dalam daftar
        $detail = $response->json('error.message') ?? $response->json('0.error.message');
        $detail = is_string($detail) ? $detail : '';

        if ($this->apiKey !== null) {
            $detail = str_replace($this->apiKey, '[kunci]', $detail);
        }

        return trim("LLM menolak permintaan (HTTP {$response->status()}). ".Str::limit($detail, 300));
    }
}
