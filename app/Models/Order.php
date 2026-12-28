<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_QUOTED = 'quoted';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_IN_PRODUCTION = 'in_production';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_QUOTED,
        self::STATUS_APPROVED,
        self::STATUS_IN_PRODUCTION,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = ['status', 'due_date'];

    protected function casts(): array
    {
        return ['due_date' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(PrintingBusiness::class, 'printing_business_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function isReadyForProduction(): bool
    {
        $this->loadMissing('items');

        return $this->items->isNotEmpty()
            && $this->items->every(fn (OrderItem $item): bool => $item->hasApprovedLatestArtwork());
    }

    public function fulfillments(): HasMany
    {
        return $this->hasMany(Fulfillment::class)->latest('id');
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function isApprovedForDispatch(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_IN_PRODUCTION, self::STATUS_COMPLETED], true);
    }
}
