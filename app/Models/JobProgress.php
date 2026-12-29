<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobProgress extends Model
{
    protected $table = 'job_progresses';

    public const STATE_STARTED = 'started';
    public const STATE_COMPLETED = 'completed';

    public const STATES = [
        self::STATE_STARTED,
        self::STATE_COMPLETED,
    ];

    protected $fillable = [
        'production_job_id',
        'workflow_step_id',
        'user_id',
        'state',
        'completed_quantity',
        'notes',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'production_job_id' => 'integer',
            'workflow_step_id' => 'integer',
            'user_id' => 'integer',
            'completed_quantity' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function productionJob(): BelongsTo
    {
        return $this->belongsTo(ProductionJob::class);
    }

    public function workflowStep(): BelongsTo
    {
        return $this->belongsTo(WorkflowStep::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
