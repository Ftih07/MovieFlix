<?php

namespace App\Services\Agent;

/**
 * Dua pertanyaan pendek ke LLM sebelum agen bekerja: apakah instruksinya tugas agen, dan apakah
 * admin ingin dibuatkan usulan atau hanya melihat.
 *
 * Terpisah dari pekerjaan utama, karena LLM yang sudah diberi urutan kerja hampir selalu
 * mengerjakan semuanya. Ditanyakan satu per satu, karena tiga pilihan sekaligus lebih sering salah.
 */
enum InstructionCheck: string
{
    case Scope = 'classify_instruction';
    case Mode = 'classify_request';

    /** @return array<int, array<string, string>> */
    public function messages(string $instruction): array
    {
        $prompt = match ($this) {
            self::Scope => <<<'PROMPT'
            Anda memilah instruksi admin bioskop. Jangan mengerjakan instruksinya, hanya tentukan topiknya lewat tool classify_instruction.

            Tugas yang bisa dikerjakan hanya satu: mencari jadwal sepi dan mengusulkan promo atau diskon supaya penontonnya bertambah.
            - jadwal_sepi_atau_promo: instruksi yang menyangkut tugas itu, walaupun singkat, samar, atau bercampur dengan permintaan lain.
            - di_luar_tugas: instruksi yang sama sekali tidak menyangkut tugas itu, misalnya pertanyaan umum, sapaan, atau hanya meminta mengubah harga, menandai lunas, menghapus data, atau mengirim pesan.
            PROMPT,
            self::Mode => <<<'PROMPT'
            Anda memilah instruksi admin bioskop. Jangan mengerjakan instruksinya, hanya jawab lewat tool classify_request.

            Apakah admin ingin dibuatkan usulan promo, atau hanya ingin melihat data jadwal?
            - buat_usulan: admin ingin jadwal sepi diisi, penonton bertambah, atau promo dibuat. Pilih ini bila tidak jelas.
            - hanya_lihat: admin hanya bertanya atau mengecek jadwal, atau melarang membuat usulan atau promo.

            Contoh:
            - "Isi jadwal sepi besok" => buat_usulan
            - "Bantu supaya bioskop ramai" => buat_usulan
            - "Jadwal mana yang kosong?" => hanya_lihat
            - "Periksa jadwal sepi, belum perlu promo" => hanya_lihat
            PROMPT,
        };

        return [
            ['role' => 'system', 'content' => $prompt],
            ['role' => 'user', 'content' => $instruction],
        ];
    }

    /** Dikirim sekali bila jawaban pertama tidak bisa dibaca. */
    public function reminder(): string
    {
        return "[Pesan sistem] Panggil {$this->value} dengan kolom {$this->field()} yang berisi salah satu dari: ".implode(', ', $this->answers()).'.';
    }

    /** @return array<int, array<string, mixed>> */
    public function definitions(): array
    {
        return [[
            'type' => 'function',
            'function' => [
                'name' => $this->value,
                'description' => 'Catat hasil pemilahan instruksi admin.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [$this->field() => ['type' => 'string', 'enum' => $this->answers()]],
                    'required' => [$this->field()],
                    'additionalProperties' => false,
                ],
            ],
        ]];
    }

    /** Apakah jawabannya membatasi run; null bila jawabannya tidak bisa dibaca. */
    public function restricts(LlmResponse $response): ?bool
    {
        $call = $response->toolCalls[0] ?? null;
        $answer = $call?->name === $this->value ? ($call->arguments[$this->field()] ?? null) : null;

        return in_array($answer, $this->answers(), true) ? $answer === $this->answers()[1] : null;
    }

    /** Jangan diganti tanpa mencoba LLM-nya: dengan nama "answer", qwen3:8b mengirim kolom lain. */
    private function field(): string
    {
        return match ($this) {
            self::Scope => 'topic',
            self::Mode => 'want',
        };
    }

    /** @return array{string, string} Jawaban biasa, lalu jawaban yang membatasi run */
    private function answers(): array
    {
        return match ($this) {
            self::Scope => ['jadwal_sepi_atau_promo', 'di_luar_tugas'],
            self::Mode => ['buat_usulan', 'hanya_lihat'],
        };
    }
}
