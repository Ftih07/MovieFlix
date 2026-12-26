<?php

namespace App\Services\Agent\Tools;

use App\Services\Agent\AgentContext;

/** Satu aksi yang bisa diminta LLM. Hasilnya dikirim ke LLM, jadi tidak boleh memuat data pelanggan. */
interface AgentTool
{
    public function name(): string;

    /** Penjelasan untuk LLM. */
    public function description(): string;

    /** @return array<string, array<string, mixed>> Skema JSON setiap argumen */
    public function parameters(): array;

    /** @return array<string, array<int, mixed>> Aturan validasi Laravel; argumen lain dibuang */
    public function rules(): array;

    /**
     * @param  array<string, mixed>  $arguments  Sudah lolos rules()
     * @return array<string, mixed>
     *
     * @throws ToolRejected bila permintaannya sah tetapi belum boleh dijalankan
     */
    public function handle(array $arguments, AgentContext $context): array;
}
