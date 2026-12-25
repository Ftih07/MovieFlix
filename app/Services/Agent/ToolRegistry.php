<?php

namespace App\Services\Agent;

use App\Services\Agent\Tools\AgentTool;
use App\Services\Agent\Tools\GetActivePromos;
use App\Services\Agent\Tools\GetShowtimeOccupancy;
use App\Services\Agent\Tools\GetTopSnacks;
use App\Services\Agent\Tools\ProposePromo;
use App\Services\Agent\Tools\SetPlan;
use App\Services\Agent\Tools\ToolRejected;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Satu-satunya daftar aksi yang bisa diminta LLM; nama lain ditolak.
 *
 * Jangan menambah tool yang mengubah harga, menandai lunas, menghapus data, atau mengirim pesan.
 */
class ToolRegistry
{
    /** @var array<string, AgentTool> */
    private array $tools = [];

    public function __construct(AgentTool ...$tools)
    {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    public static function default(): self
    {
        return new self(
            app(SetPlan::class),
            app(GetShowtimeOccupancy::class),
            app(GetActivePromos::class),
            app(GetTopSnacks::class),
            app(ProposePromo::class),
        );
    }

    /** Salinan tanpa tool ini; permintaan ke tool itu ditolak seperti tool yang tidak dikenal. */
    public function without(string $name): self
    {
        return new self(...array_values(array_diff_key($this->tools, [$name => true])));
    }

    /** @return array<int, array<string, mixed>> Daftar tool dalam format OpenAI */
    public function definitions(): array
    {
        return array_map(fn (AgentTool $tool) => [
            'type' => 'function',
            'function' => [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => [
                    'type' => 'object',
                    'properties' => (object) $tool->parameters(),
                    'required' => array_keys(array_filter($tool->rules(), fn (array $rules) => in_array('required', $rules, true))),
                    'additionalProperties' => false,
                ],
            ],
        ], array_values($this->tools));
    }

    /** @param array<string, mixed>|null $arguments null bila argumen dari LLM tidak terbaca */
    public function call(string $name, ?array $arguments, AgentContext $context): ToolResult
    {
        $tool = $this->tools[$name] ?? null;

        if ($tool === null) {
            return ToolResult::rejected('Tool tidak dikenal. Yang tersedia: '.implode(', ', array_keys($this->tools)).'.');
        }

        if ($arguments === null) {
            return ToolResult::rejected('Argumen harus berupa objek JSON yang utuh.');
        }

        $ignored = array_values(array_diff(array_keys($arguments), array_keys($tool->parameters())));
        $validator = Validator::make($arguments, $tool->rules());

        if ($validator->fails()) {
            return ToolResult::rejected('Argumen salah: '.implode(' ', $validator->errors()->all()), $ignored);
        }

        try {
            return ToolResult::ok($tool->handle($validator->validated(), $context), $ignored);
        } catch (ToolRejected $e) {
            return ToolResult::rejected($e->getMessage(), $ignored);
        } catch (Throwable $e) {
            report($e);

            return ToolResult::error($ignored);
        }
    }
}
