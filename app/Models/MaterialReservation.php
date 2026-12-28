<?php

namespace App\Models;

use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialReservation extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_RELEASED = 'released';
    public const STATUS_CONSUMED = 'consumed';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_RELEASED,
        self::STATUS_CONSUMED,
    ];

    protected $fillable = [
        'material_id',
        'production_job_id',
        'order_item_id',
        'user_id',
        'quantity',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'material_id' => 'integer',
            'production_job_id' => 'integer',
            'order_item_id' => 'integer',
            'user_id' => 'integer',
            'quantity' => 'float',
        ];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function reserve(): bool
    {
        if ($this->exists) {
            return false;
        }

        $saved = app(InventoryService::class)->reserveForJob(
            $this->material,
            $this->creator,
            (float) $this->quantity,
            $this->production_job_id,
            $this->orderItem,
        );

        $this->setRawAttributes($saved->getAttributes(), true);
        $this->exists = true;

        return true;
    }

    public function release(): bool
    {
        if (!$this->exists || !$this->isActive()) {
            return false;
        }

        $updated = app(InventoryService::class)->releaseReservation($this);
        $this->setRawAttributes($updated->getAttributes(), true);

        return true;
    }
}
