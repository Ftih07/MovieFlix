<?php

namespace App\Services\Agent;

use App\Models\AgentStep;

/** Hasil satu tool call. $data dikirim ke LLM; sisanya untuk catatan di agent_steps. */
final readonly class ToolResult
{
    /**
     * @param  string  $status  Konstanta di AgentStep
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $ignoredArguments  Argumen dari LLM yang tidak dikenal
     */
    private function __construct(public string $status, public array $data, public array $ignoredArguments = []) {}

    public static function ok(array $data, array $ignoredArguments = []): self
    {
        return new self(AgentStep::OK, $data, $ignoredArguments);
    }

    public static function rejected(string $reason, array $ignoredArguments = []): self
    {
        return new self(AgentStep::REJECTED, ['error' => $reason], $ignoredArguments);
    }

    public static function error(array $ignoredArguments = []): self
    {
        return new self(AgentStep::ERROR, ['error' => 'Tool gagal dijalankan karena kesalahan di server.'], $ignoredArguments);
    }
}
