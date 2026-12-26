<?php

namespace App\Models\Concerns;

/**
 * Menolak penghapusan yang ikut menghapus riwayat penjualan, karena basis data menghapusnya berantai.
 * Hanya berlaku lewat model; Model::where(...)->delete() melewatinya.
 */
trait GuardsDeletion
{
    /** @return string|null Alasan untuk admin; null bila boleh dihapus */
    abstract public function deletionProblem(): ?string;

    protected static function bootGuardsDeletion(): void
    {
        // Nilai selain null menghentikan pendengar berikutnya, jadi true tidak boleh dikembalikan
        static::deleting(fn (self $model): ?bool => $model->deletionProblem() === null ? null : false);
    }
}
