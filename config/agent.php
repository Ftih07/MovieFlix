<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Agen AI
    |--------------------------------------------------------------------------
    |
    | Pengaturan agen operasional di panel admin. Rancangannya ada di
    | docs/AGENT.md. Alamat dan kunci LLM hanya ditulis di .env.
    |
    */

    'enabled' => (bool) env('AGENT_ENABLED', true),

    // Penyedia dengan API yang kompatibel dengan OpenAI: Ollama di lokal, Gemini di server
    'llm' => [
        'base_url' => rtrim((string) env('LLM_BASE_URL'), '/') ?: null,
        'model' => env('LLM_MODEL') ?: null,
        'api_key' => env('LLM_API_KEY') ?: null,
        // Tidak dikirim bila kosong
        'reasoning_effort' => env('LLM_REASONING_EFFORT') ?: null,
        // Detik per panggilan. Nol berarti tanpa batas, jadi baris kosong memakai bawaan
        'timeout' => (int) env('LLM_TIMEOUT') ?: 120,
    ],

    'max_discount_percent' => (int) env('AGENT_MAX_DISCOUNT_PERCENT', 30),

    // Pasangan batas:diskon. Slot dengan baseline di bawah 10% mendapat diskon 30%, dan seterusnya
    'discount_tiers' => (string) env('AGENT_DISCOUNT_TIERS', '10:30,20:20,30:10'),

    'max_quota' => (int) env('AGENT_MAX_QUOTA', 100),

    // Batas potongan setara sekian tiket termahal
    'max_discount_tickets' => (int) env('AGENT_MAX_DISCOUNT_TICKETS', 4),

    // Instruksi per admin dalam 10 menit; nol atau kosong memakai bawaan
    'run_limit' => max(1, (int) env('AGENT_RUN_LIMIT') ?: 5),

    // Semua admin, dihitung per hari. Nol menghentikan semua run baru
    'daily_token_limit' => (int) env('AGENT_DAILY_TOKEN_LIMIT', 500000),

];
