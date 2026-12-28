<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * TEMPORARY STUB for Member 3's F11 WorkflowTemplate model.
 */
class WorkflowTemplate extends Model
{
    protected $fillable = [
        'printing_business_id',
        'name',
        'category',
        'method',
        'stages',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'printing_business_id' => 'integer',
            'stages' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(PrintingBusiness::class, 'printing_business_id');
    }

    public function productionJobs(): HasMany
    {
        return $this->hasMany(ProductionJob::class);
    }

    public function matchesOrderItem(OrderItem $orderItem): bool
    {
        $orderItem->loadMissing('variant.product');
        $variant = $orderItem->variant;
        if ($variant === null) {
            return false;
        }

        if (strcasecmp($this->method, (string) $variant->method) !== 0) {
            return false;
        }

        if ($this->category !== null && $this->category !== '' && $variant->product !== null) {
            return strcasecmp($this->category, (string) $variant->product->category) === 0;
        }

        return true;
    }
}
