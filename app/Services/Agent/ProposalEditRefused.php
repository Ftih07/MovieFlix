<?php

namespace App\Services\Agent;

use DomainException;

/** Perubahan admin atas usulan tidak bisa dipakai. Usulannya sendiri tidak berubah. */
class ProposalEditRefused extends DomainException
{
    /** @param array<string, string> $errors Penjelasan per kolom formulir; kosong bila usulannya sudah diputuskan lebih dulu */
    public function __construct(public readonly array $errors = [])
    {
        parent::__construct($errors === [] ? 'Usulan sudah diputuskan lebih dulu.' : implode(' ', $errors));
    }
}
