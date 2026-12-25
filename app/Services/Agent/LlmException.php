<?php

namespace App\Services\Agent;

use RuntimeException;
use Throwable;

/** Gangguan LLM. $errorCode sama dengan nilai agent_runs.error_code. */
class LlmException extends RuntimeException
{
    public const UNAVAILABLE = 'llm_unavailable';

    public const INVALID_RESPONSE = 'llm_invalid_response';

    private function __construct(public readonly string $errorCode, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }

    /** LLM mati, waktu habis, atau kuotanya habis. */
    public static function unavailable(string $message, ?Throwable $previous = null): self
    {
        return new self(self::UNAVAILABLE, $message, $previous);
    }

    /** LLM menjawab, tetapi isinya tidak bisa dibaca. */
    public static function invalidResponse(string $message, ?Throwable $previous = null): self
    {
        return new self(self::INVALID_RESPONSE, $message, $previous);
    }
}
