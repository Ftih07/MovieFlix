<?php

namespace App\Services\Agent;

use RuntimeException;
use Throwable;

/** Gangguan LLM. $errorCode sama dengan nilai agent_runs.error_code. */
class LlmException extends RuntimeException
{
    public const UNAVAILABLE = 'llm_unavailable';

    public const INVALID_RESPONSE = 'llm_invalid_response';

    private function __construct(public readonly string $errorCode, string $message, ?Throwable $previous = null, public readonly bool $isRateLimited = false, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message, previous: $previous);
    }

    /** LLM mati, waktu habis, atau kuotanya habis. */
    public static function unavailable(string $message, ?Throwable $previous = null): self
    {
        return new self(self::UNAVAILABLE, $message, $previous);
    }

    /**
     * Terlalu banyak permintaan dalam waktu singkat; bisa dicoba lagi setelah menunggu.
     *
     * @param  int|null  $retryAfter  Detik; null bila penyedianya tidak menyebutkan
     */
    public static function rateLimited(string $message, ?int $retryAfter): self
    {
        return new self(self::UNAVAILABLE, $message, isRateLimited: true, retryAfter: $retryAfter);
    }

    /** LLM menjawab, tetapi isinya tidak bisa dibaca. */
    public static function invalidResponse(string $message, ?Throwable $previous = null): self
    {
        return new self(self::INVALID_RESPONSE, $message, $previous);
    }
}
