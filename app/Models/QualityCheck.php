<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QualityCheck extends Model
{
    public const RESOLUTION_PASSED = 'passed';
    public const RESOLUTION_REPRINT_REQUIRED = 'reprint_required';
    public const RESOLUTION_WAIVED = 'waived';
    public const RESOLUTION_RESOLVED = 'resolved';

    public const RESOLUTIONS = [
        self::RESOLUTION_PASSED,
        self::RESOLUTION_REPRINT_REQUIRED,
        self::RESOLUTION_WAIVED,
        self::RESOLUTION_RESOLVED,
    ];

    protected $fillable = [
        'production_job_id',
        'user_id',
        'accepted_qty',
        'rejected_qty',
        'notes',
        'resolution_state',
        'waived_by_id',
        'waived_at',
        'waiver_notes',
        'inspected_at',
    ];

    protected function casts(): array
    {
        return [
            'production_job_id' => 'integer',
            'user_id' => 'integer',
            'accepted_qty' => 'integer',
            'rejected_qty' => 'integer',
            'waived_by_id' => 'integer',
            'waived_at' => 'datetime',
            'inspected_at' => 'datetime',
        ];
    }

    public function productionJob(): BelongsTo
    {
        return $this->belongsTo(ProductionJob::class);
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function waiverManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waived_by_id');
    }

    public function reprintJobs(): HasMany
    {
        return $this->hasMany(ReprintJob::class);
    }

    public function isUnresolved(): bool
    {
        return $this->rejected_qty > 0 && $this->resolution_state === self::RESOLUTION_REPRINT_REQUIRED;
    }
}
