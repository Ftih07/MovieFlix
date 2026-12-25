<?php

namespace App\Models;

use App\Services\Agent\InstructionCheck;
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
