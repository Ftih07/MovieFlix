<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Menolak teks yang memuat email atau nomor telepon, supaya data pelanggan tidak ikut terkirim ke LLM. */
class NoContactDetails implements ValidationRule
{
    private const EMAIL = '/[^\s@]+@[^\s@]+\.[^\s@]+/u';

    /** Tanggal dan jam dibuang dulu, karena deretannya bisa mirip nomor telepon. */
    private const DATE_OR_TIME = '~(?<![\d.\-/])(?:\d{4}-\d{2}-\d{2}|\d{1,2}([-/.])\d{1,2}\1(?:\d{4}|\d{2})|\d{1,2}[.:]\d{2})(?![\-/.]?\d)~';

    /** Diawali 0, 62, atau +, dengan pemisah di antara angkanya; atau 9 angka lebih tanpa pemisah. */
    private const PHONE = '/(?<![\d.])(?:\+\d|62|0)(?:[\s().-]{0,2}\d){7,}|\d{9,}/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $text = is_string($value) ? $value : '';

        if (preg_match(self::EMAIL, $text) || preg_match(self::PHONE, (string) preg_replace(self::DATE_OR_TIME, ' ; ', $text))) {
            $fail('Jangan menulis email atau nomor telepon. Instruksi ini dikirim ke layanan AI.');
        }
    }
}
