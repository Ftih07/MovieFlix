<?php

namespace App\Filament\Concerns;

use App\Models\AgentProposal;
use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Services\Agent\InstructionCheck;
use App\Services\Agent\InstructionFilter;
use App\Services\Agent\ShowtimeFilter;
use App\Services\Agent\TextGuard;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Kalimat untuk run, langkah, dan usulan agen; dipakai halaman Asisten dan riwayatnya. */
trait DescribesAgentRuns
{
    /** @return array{label: string, color: string} */
    public function runStatus(AgentRun $run): array
    {
        if ($run->wasDeclined()) {
            return ['label' => 'Tidak dikerjakan', 'color' => 'warning'];
        }

        return match ($run->status) {
            AgentRun::QUEUED => ['label' => 'Menunggu giliran', 'color' => 'gray'],
            AgentRun::RUNNING => ['label' => 'Sedang bekerja', 'color' => 'info'],
            AgentRun::COMPLETED => ['label' => 'Selesai', 'color' => 'success'],
            default => ['label' => 'Gagal', 'color' => 'danger'],
        };
    }

    public function failureMessage(AgentRun $run): string
    {
        return match ($run->error_code) {
            'llm_unavailable' => 'Layanan AI tidak bisa dihubungi atau terlalu lama menjawab. Coba lagi beberapa saat lagi.',
            'llm_invalid_response' => 'Jawaban AI tidak bisa dibaca. Coba lagi, atau tulis instruksinya dengan lebih sederhana.',
            'loop_detected' => 'AI mengulang langkah yang sama berulang kali, jadi pekerjaannya dihentikan. Coba lagi dengan instruksi yang lebih jelas.',
            'limit_reached' => 'Batas waktu atau batas langkah habis sebelum pekerjaannya selesai. Coba periode yang lebih pendek.',
            'budget_exceeded' => 'Batas pemakaian AI hari ini sudah habis. Bisa dipakai lagi besok, atau minta pengelola server menaikkan batasnya.',
            'filter_unclear' => 'Batasan di instruksi (film, studio, atau hari) tidak bisa dipastikan AI. Tulis lebih sederhana, misalnya: Isi jadwal sepi Studio 2 di akhir pekan.',
            'worker_timeout' => $run->started_at === null
                ? 'Antrean di server tidak berjalan, jadi pekerjaannya tidak sempat dimulai. Minta pengelola server menjalankannya, lalu coba lagi.'
                : 'Pekerjaan terhenti di server sebelum selesai. Coba lagi.',
            default => 'Terjadi kesalahan di server. Rinciannya ada di log.',
        };
    }

    /** @return array{label: string, color: string} */
    public function stepStatus(AgentStep $step): array
    {
        return match ($step->status) {
            AgentStep::OK => ['label' => 'Berhasil', 'color' => 'success'],
            AgentStep::REJECTED => ['label' => 'Ditolak', 'color' => 'warning'],
            default => ['label' => 'Gagal', 'color' => 'danger'],
        };
    }

    public function stepLabel(AgentStep $step): string
    {
        return match ($step->tool) {
            'set_plan' => 'Menyusun rencana',
            'get_showtime_occupancy' => 'Membaca jadwal sepi',
            'get_active_promos' => 'Memeriksa promo yang sudah ada',
            'get_top_snacks' => 'Membaca snack terlaris',
            'propose_promo' => 'Mengusulkan promo',
            InstructionCheck::Scope->value, InstructionCheck::Mode->value => 'Memeriksa instruksi',
            InstructionFilter::NAME => 'Memahami batasan',
            // AI bisa meminta tool apa saja; nama yang tidak dikenal selalu ditolak
            default => "Meminta {$step->tool}",
        };
    }

    /** Isi singkat hasil langkah; null bila tidak ada yang bisa ditampilkan. */
    public function stepDetail(AgentStep $step): ?string
    {
        $result = $step->result ?? [];

        if ($step->status !== AgentStep::OK) {
            return $result['error'] ?? null;
        }

        return match (true) {
            isset($result['out_of_scope']) => 'Di luar tugas asisten',
            isset($result['view_only']) => 'Hanya melihat, tanpa usulan',
            $step->tool === InstructionFilter::NAME => $this->scopeText(ShowtimeFilter::fromArray($result)),
            isset($result['saved_steps']) => "{$result['saved_steps']} langkah",
            isset($result['needs_promo'], $result['showtimes_in_period']) => "{$result['needs_promo']} dari {$result['showtimes_in_period']} jadwal perlu promo"
                .(empty($result['already_targeted']) ? '' : ", {$result['already_targeted']} sudah punya promo atau usulan"),
            isset($result['promo_count']) => "{$result['promo_count']} promo aktif atau akan datang",
            isset($result['snacks']) => count($result['snacks']).' produk',
            isset($result['group'], $result['discount_percent'], $result['showtime_count']) => "Kelompok {$result['group']}: diskon {$result['discount_percent']}% untuk {$result['showtime_count']} jadwal",
            default => null,
        };
    }

    /** Jadwal mana saja yang dikerjakan, menurut batasan di instruksinya. */
    public function scopeText(ShowtimeFilter $filter): string
    {
        return match (true) {
            // Yang diminta tidak ada di data
            in_array([], $filter->only, true) => 'Tidak ada jadwal yang cocok',
            $filter->describe() !== '' => ucfirst($filter->describe()),
            default => 'Semua film, studio, dan hari',
        };
    }

    /** @return array{label: string, color: string} */
    public function proposalStatus(AgentProposal $proposal): array
    {
        return match ($proposal->status) {
            AgentProposal::EXECUTED => ['label' => $proposal->final_payload === null ? 'Disetujui' : 'Disetujui dengan perubahan', 'color' => 'success'],
            AgentProposal::REJECTED => ['label' => 'Ditolak', 'color' => 'gray'],
            AgentProposal::FAILED => ['label' => 'Tidak bisa dijalankan', 'color' => 'danger'],
            AgentProposal::EXECUTING => ['label' => 'Sedang diproses', 'color' => 'info'],
            default => $proposal->isAwaitingDecision()
                ? ['label' => 'Menunggu', 'color' => 'warning']
                : ['label' => 'Kedaluwarsa', 'color' => 'gray'],
        };
    }

    /** Bagian instruksi yang tidak punya tool, dikenali server dari kata-katanya. */
    public function refusedText(AgentRun $run): ?string
    {
        $forbidden = TextGuard::forbidden($run->instruction);

        return $forbidden === [] ? null : 'Asisten tidak punya wewenang untuk '.implode(', ', $forbidden).'. Bila Anda memintanya, bagian itu tidak dikerjakan.';
    }

    public function dateTime(string|CarbonInterface $value): string
    {
        return CarbonImmutable::parse($value)->locale('id')->isoFormat('dddd, D MMM YYYY HH:mm');
    }

    public function decimal(float $value): string
    {
        return str_replace('.', ',', (string) $value);
    }
}
