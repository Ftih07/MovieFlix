<?php

namespace App\Services\Agent;

use App\Models\AgentProposal;
use App\Models\Promo;
use App\Models\Showtime;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Satu-satunya kelas agen yang membuat promo, dan hanya dari keputusan admin. Jangan dipanggil dari tool.
 *
 * Kedua metode mengembalikan usulan terbaru. Bila usulan sudah diputuskan lebih dulu, isinya tidak berubah.
 */
class ProposalExecutor
{
    public function __construct(private readonly OccupancyService $occupancy) {}

    /**
     * Buat promonya bila usulan masih sesuai dengan data saat ini. Bila tidak, usulan ditandai gagal
     * beserta alasannya; targetnya tidak dikurangi diam-diam, karena admin menyetujui isi yang ia lihat.
     *
     * @throws AuthorizationException
     */
    public function approve(AgentProposal $proposal, User $admin): AgentProposal
    {
        $this->authorize($admin);
        $showtimeIds = $proposal->payload['showtime_ids'] ?? [];

        // Bila ada kesalahan tak terduga, semuanya batal dan usulan kembali menunggu
        DB::transaction(function () use ($proposal, $admin, $showtimeIds) {
            if (! $this->decide($proposal, $admin, ['status' => AgentProposal::EXECUTING])) {
                return;
            }

            // Persetujuan lain untuk jadwal yang sama menunggu di sini. Jangan membaca apa pun sebelum kunci ini:
            // di MySQL, SELECT biasa membuat promo yang baru dibuat admin lain tidak terlihat.
            $showtimes = Showtime::whereKey($showtimeIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $current = AgentProposal::with('run')->findOrFail($proposal->id);

            if ($current->expires_at->lte(now())) {
                $current->update(['status' => AgentProposal::EXPIRED, 'failure_reason' => 'Usulan sudah kedaluwarsa.']);

                return;
            }

            $problem = $this->problem($current, $showtimes);

            if ($problem !== null) {
                $current->update(['status' => AgentProposal::FAILED, 'failure_reason' => $problem]);

                return;
            }

            $current->result()->associate($this->createPromo($current->payload));
            $current->update(['status' => AgentProposal::EXECUTED]);
        }, attempts: 3);

        return AgentProposal::findOrFail($proposal->id);
    }

    /** @throws AuthorizationException */
    public function reject(AgentProposal $proposal, User $admin, ?string $note = null): AgentProposal
    {
        $this->authorize($admin);
        $this->decide($proposal, $admin, ['status' => AgentProposal::REJECTED, 'decision_note' => $note]);

        return AgentProposal::findOrFail($proposal->id);
    }

    private function authorize(User $admin): void
    {
        // Dibaca ulang, karena perannya bisa dicabut saat halaman masih terbuka
        if ($admin->fresh()?->role !== 'admin') {
            throw new AuthorizationException('Hanya admin yang boleh memutuskan usulan agen.');
        }
    }

    /**
     * Satu UPDATE, supaya klik ganda atau dua admin sekaligus hanya menghasilkan satu keputusan.
     *
     * @param  array<string, mixed>  $values
     */
    private function decide(AgentProposal $proposal, User $admin, array $values): bool
    {
        return AgentProposal::whereKey($proposal->id)->where('status', AgentProposal::PENDING)
            ->update($values + ['decided_by' => $admin->id, 'decided_at' => now()]) === 1;
    }

    /**
     * Alasan usulan tidak bisa dijalankan, untuk dibaca admin; null bila masih sesuai.
     *
     * @param  Collection<int, Showtime>  $showtimes  Jadwal target yang masih ada, menurut ID
     */
    private function problem(AgentProposal $proposal, Collection $showtimes): ?string
    {
        if ($proposal->type !== AgentProposal::TYPE_PROMO) {
            return 'Jenis usulan ini belum didukung.';
        }

        try {
            $tiers = DiscountTiers::fromConfig();
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }

        $payload = $proposal->payload;
        $targets = collect($proposal->evidence['showtimes']);
        $showtimes->load('studio');
        $promoted = $this->occupancy->promotedIds();
        $occupancy = $this->occupancy->currentOccupancy($showtimes);

        $checks = [
            'Jadwal target sudah dihapus' => fn (array $target) => ! $showtimes->has($target['id']),
            'Jadwal target sudah mulai' => fn (array $target) => $this->occupancy->startsAt($showtimes[$target['id']])->lte(now()),
            'Jadwal target berubah sejak diusulkan' => fn (array $target) => $this->changed($target, $showtimes[$target['id']]),
            'Jadwal target sudah punya promo lain' => fn (array $target) => $promoted->contains($target['id']),
            'Jadwal target sudah tidak sepi' => fn (array $target) => $occupancy[$target['id']] >= $tiers->quietLimit(),
        ];

        foreach ($checks as $message => $isProblem) {
            $affected = $targets->filter($isProblem);

            if ($affected->isNotEmpty()) {
                return "{$message}: {$affected->map($this->label(...))->join('; ')}.";
            }
        }

        $allowed = $targets->every(fn (array $target) => $tiers->groupFor((float) $target['baseline']) === $payload['group'])
            && $payload['discount_value'] === $tiers->discountFor($payload['group'], $proposal->run->max_discount_percent);

        return $allowed ? null : 'Diskon usulan ini tidak lagi sesuai dengan aturan diskon yang berlaku.';
    }

    /** Diskon, batas potongan, dan masa berlakunya dihitung dari angka-angka ini. */
    private function changed(array $target, Showtime $showtime): bool
    {
        return $this->occupancy->startsAt($showtime)->toDateTimeString() !== $target['starts_at']
            || (int) $showtime->price !== $target['price']
            || $showtime->studio->name !== $target['studio'];
    }

    private function label(array $target): string
    {
        return $target['movie'].', '.CarbonImmutable::parse($target['starts_at'])->locale('id')->isoFormat('dddd D MMM HH:mm');
    }

    private function createPromo(array $payload): Promo
    {
        $promo = Promo::create([
            'name' => $payload['name'],
            'code' => $payload['code'],
            'discount_type' => $payload['discount_type'],
            'discount_value' => $payload['discount_value'],
            'max_discount' => $payload['max_discount'],
            'quota' => $payload['quota'],
            'start_date' => now(),
            'end_date' => $payload['end_date'],
            'targets_showtimes' => true,
        ]);
        $promo->showtimes()->attach($payload['showtime_ids']);

        return $promo;
    }
}
