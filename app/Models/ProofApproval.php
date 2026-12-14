<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProofApproval extends Model
{
    public const DECISION_PENDING = 'pending';
    public const DECISION_APPROVED = 'approved';
    public const DECISION_REJECTED = 'rejected';

    public const DECISIONS = [
        self::DECISION_PENDING,
        self::DECISION_APPROVED,
        self::DECISION_REJECTED,
    ];

    protected $fillable = [
        'artwork_version_id',
        'order_item_id',
        'user_id',
        'sent_by_user_id',
        'decision',
        'proof_notes',
        'customer_notes',
        'sent_at',
        'approved_at',
        'invalidated_at',
    ];

    protected function casts(): array
    {
        return [
            'artwork_version_id' => 'integer',
            'order_item_id' => 'integer',
            'user_id' => 'integer',
            'sent_by_user_id' => 'integer',
            'sent_at' => 'datetime',
            'approved_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    public function artworkVersion(): BelongsTo
    {
        return $this->belongsTo(ArtworkVersion::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    public function approve(User $customer, ?string $notes = null): self
    {
        $this->user_id = $customer->id;
        $this->decision = self::DECISION_APPROVED;
        $this->customer_notes = $notes;
        $this->approved_at = now();
        $this->save();

        return $this;
    }

    public function reject(User $customer, ?string $notes = null): self
    {
        $this->user_id = $customer->id;
        $this->decision = self::DECISION_REJECTED;
        $this->customer_notes = $notes;
        $this->approved_at = null;
        $this->save();

        return $this;
    }

    public function invalidate(): self
    {
        if ($this->invalidated_at === null) {
            $this->invalidated_at = now();
            $this->save();
        }

        return $this;
    }

    public function isPending(): bool
    {
        return $this->decision === self::DECISION_PENDING && $this->invalidated_at === null;
    }

    public function isApproved(): bool
    {
        return $this->decision === self::DECISION_APPROVED && $this->invalidated_at === null;
    }

    public function isRejected(): bool
    {
        return $this->decision === self::DECISION_REJECTED;
    }

    public function isInvalidated(): bool
    {
        return $this->invalidated_at !== null;
    }
}
