<?php

namespace App\Services\Agent;

use RuntimeException;

/** Run dihentikan AgentRunner, bukan karena gangguan LLM. $errorCode disimpan di agent_runs.error_code. */
class AgentStopped extends RuntimeException
{
    private function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    /** Batas putaran atau waktu habis. */
    public static function limitReached(string $message): self
    {
        return new self('limit_reached', $message);
    }

    /** Token hari ini sudah habis sebelum run dimulai. */
    public static function budgetExceeded(string $message): self
    {
        return new self('budget_exceeded', $message);
    }

    /** Instruksinya menyebut film, studio, atau hari, tetapi LLM tidak bisa memastikan batasannya. */
    public static function filterUnclear(string $message): self
    {
        return new self('filter_unclear', $message);
    }

    /** LLM mengulang permintaan yang sama. */
    public static function loopDetected(string $message): self
    {
        return new self('loop_detected', $message);
    }
}
