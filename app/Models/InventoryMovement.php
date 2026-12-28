<?php

namespace App\Models;

use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    public const TYPE_RECEIPT = 'receipt';
    public const TYPE_USAGE = 'usage';
    public const TYPE_RETURN = 'return';
    public const TYPE_CORRECTION = 'correction';

    public const TYPES = [
        self::TYPE_RECEIPT,
        self::TYPE_USAGE,
        self::TYPE_RETURN,
        self::TYPE_CORRECTION,
    ];

    protected $fillable = [
        'material_id',
        'user_id',
        'production_job_id',
        'type',
        'quantity',
        'reason',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'material_id' => 'integer',
            'user_id' => 'integer',
            'production_job_id' => 'integer',
            'quantity' => 'float',
            'occurred_at' => 'datetime',
        ];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function post(): bool
    {
        if ($this->exists) {
            return false;
        }

        $saved = app(InventoryService::class)->postMovement(
            $this->material,
            $this->recorder,
            (string) $this->type,
            (float) $this->quantity,
            (string) $this->reason,
            $this->production_job_id,
            $this->occurred_at,
        );

        $this->setRawAttributes($saved->getAttributes(), true);
        $this->exists = true;

        return true;
    }
}
