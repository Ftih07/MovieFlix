<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu tool yang diminta LLM di dalam sebuah run. */
class AgentStep extends Model
{
    public const OK = 'ok';

    /** Tool tidak dikenal, argumennya salah, atau urutannya dilanggar. */
    public const REJECTED = 'rejected';

    /** Tool-nya sah, tetapi gagal saat dijalankan. */
    public const ERROR = 'error';

    protected $fillable = [
        'agent_run_id',
        'sequence',
        'tool',
        'arguments',
        'result',
        'status',
        'duration_ms',
    ];

    protected $casts = [
        'sequence' => 'integer',
        'arguments' => 'array',
        'result' => 'array',
        'duration_ms' => 'integer',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class, 'agent_run_id');
    }
}
