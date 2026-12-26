<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use LogicException;

/** Usulan agen. Tidak berpengaruh ke situs sebelum disetujui admin. */
class AgentProposal extends Model
{
    public const TYPE_PROMO = 'promo';

    public const PENDING = 'pending';

    public const EXECUTING = 'executing';

    public const EXECUTED = 'executed';

    public const REJECTED = 'rejected';

    public const EXPIRED = 'expired';

    public const FAILED = 'failed';

    protected $fillable = [
        'agent_run_id',
        'type',
        'payload',
        'final_payload',
        'evidence',
        'reason',
        'status',
        'expires_at',
        'decided_by',
        'decided_at',
        'decision_note',
        'failure_reason',
    ];

    protected $attributes = [
        'status' => self::PENDING,
    ];

    protected $casts = [
        'payload' => 'array',
        'final_payload' => 'array',
        'evidence' => 'array',
        'expires_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Yang dijalankan harus sama dengan yang dilihat dan disetujui admin
        static::updating(function (AgentProposal $proposal) {
            if ($proposal->isDirty(['payload', 'evidence'])) {
                throw new LogicException('Isi dan bukti usulan agen tidak boleh diubah setelah dibuat.');
            }

            if ($proposal->isDirty('final_payload') && $proposal->getOriginal('status') !== self::EXECUTING) {
                throw new LogicException('Hasil ubahan admin hanya bisa disimpan saat usulannya disetujui.');
            }
        });
    }

    /** Masih bisa disetujui atau ditolak. Usulan yang lewat waktu bisa tetap berstatus pending di tabel. */
    public function isAwaitingDecision(): bool
    {
        return $this->status === self::PENDING && $this->expires_at->gt(now());
    }

    public function scopeAwaitingDecision(Builder $query): void
    {
        $query->where('status', self::PENDING)->where('expires_at', '>', now());
    }

    /** Isi yang berlaku: hasil ubahan admin bila ada, selain itu usulan aslinya. */
    public function approvedPayload(): array
    {
        return $this->final_payload ?? $this->payload;
    }

    /** @return Collection<int, array<string, mixed>> Bukti dari server untuk jadwal yang berlaku */
    public function targets(): Collection
    {
        return collect($this->evidence['showtimes'])->whereIn('id', $this->approvedPayload()['showtime_ids'])->values();
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class, 'agent_run_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Promo atau artikel yang dibuat setelah disetujui. */
    public function result(): MorphTo
    {
        return $this->morphTo();
    }
}
