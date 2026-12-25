<?php

namespace App\Services\Agent;

use RuntimeException;

/** Instruksi baru tidak diterima. Judul dan pesannya ditampilkan ke admin. */
class RunRefused extends RuntimeException
{
    public function __construct(public readonly string $title, string $message)
    {
        parent::__construct($message);
    }
}
