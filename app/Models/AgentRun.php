<?php

namespace App\Models;

use App\Services\Agent\InstructionCheck;
use App\Services\Agent\InstructionFilter;
use App\Services\Agent\ShowtimeFilter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu instruksi admin yang dikerjakan agen AI. */
class AgentRun extends Model
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    public const FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'instruction',
        'date_from',
        'date_to',
        'max_discount_percent',
        'plan',
        'status',
        'summary',
        'coverage',
        'provider',
        'model',
        'prompt_tokens',
        'completion_tokens',
        'error_code',
        'started_at',
        'finished_at',
    ];

    protected $attributes = [
        'status' => self::QUEUED,
        'prompt_tokens' => 0,
        'completion_tokens' => 0,
    ];

    protected $casts = [
        'date_from' => 'date',
        'date_to' => 'date',
        'max_discount_percent' => 'integer',
        'plan' => 'array',
        'coverage' => 'array',
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /** Batas waktu job 4,5 menit; lebih lama dari ini berarti worker-nya mati. */
    private const STUCK_MINUTES = 6;

    /** Worker yang mati tidak sempat menandai run-nya, jadi yang terlalu lama dianggap gagal saat dilihat. */
    public function failIfStuck(): void
    {
        // finished_at dibiarkan kosong, karena waktu berhentinya tidak diketahui
        $failed = static::whereKey($this->id)
            ->whereIn('status', [self::QUEUED, self::RUNNING])
            ->whereRaw('coalesce(started_at, created_at) < ?', [now()->subMinutes(self::STUCK_MINUTES)->toDateTimeString()])
            ->update(['status' => self::FAILED, 'error_code' => 'worker_timeout']);

        if ($failed > 0) {
            $this->refresh();
        }
    }

    /** Masih menunggu giliran atau sedang dikerjakan. */
    public function isActive(): bool
    {
        return in_array($this->status, [self::QUEUED, self::RUNNING], true);
    }

    /** AI menilai instruksinya bukan tugas agen, jadi tidak ada yang dikerjakan. */
    public function wasDeclined(): bool
    {
        return $this->steps->contains('tool', InstructionCheck::Scope->value);
    }

    /** Batasan film, studio, dan hari dari instruksinya; kosong bila tidak ada. */
    public function showtimeFilter(): ShowtimeFilter
    {
        return ShowtimeFilter::fromArray($this->steps()->where('tool', InstructionFilter::NAME)->where('status', AgentStep::OK)->first()?->result);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(AgentStep::class)->orderBy('sequence');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(AgentProposal::class);
    }
}
