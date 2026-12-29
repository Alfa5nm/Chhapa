<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReprintJob extends Model
{
    protected $fillable = [
        'quality_check_id',
        'original_job_id',
        'production_job_id',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'quality_check_id' => 'integer',
            'original_job_id' => 'integer',
            'production_job_id' => 'integer',
        ];
    }

    public function qualityCheck(): BelongsTo
    {
        return $this->belongsTo(QualityCheck::class);
    }

    public function originalJob(): BelongsTo
    {
        return $this->belongsTo(ProductionJob::class, 'original_job_id');
    }

    public function productionJob(): BelongsTo
    {
        return $this->belongsTo(ProductionJob::class, 'production_job_id');
    }
}
