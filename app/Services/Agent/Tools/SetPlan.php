<?php

namespace App\Services\Agent\Tools;

use App\Services\Agent\AgentContext;

class SetPlan implements AgentTool
{
    public function name(): string
    {
        return 'set_plan';
    }

    public function description(): string
    {
        return 'Catat rencana kerja untuk instruksi admin. Wajib dipanggil pertama, sebelum tool lain.';
    }

    public function parameters(): array
    {
        return ['steps' => [
            'type' => 'array',
            'description' => 'Langkah kerja berurutan, 2 sampai 8 kalimat pendek dalam Bahasa Indonesia.',
            'items' => ['type' => 'string'],
            'minItems' => 2,
            'maxItems' => 8,
        ]];
    }

    public function rules(): array
    {
        return [
            'steps' => ['required', 'array', 'list', 'min:2', 'max:8'],
            'steps.*' => ['bail', 'string', 'filled', 'max:200', 'regex:/\S/'],
        ];
    }

    public function handle(array $arguments, AgentContext $context): array
    {
        $context->run->update(['plan' => array_map(trim(...), $arguments['steps'])]);

        return ['saved_steps' => count($arguments['steps'])];
    }
}
