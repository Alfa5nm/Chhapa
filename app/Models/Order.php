<?php

namespace App\Models;

use App\Notifications\OrderChangeStatusNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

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

    protected $fillable = ['status', 'due_date', 'notes', 'is_bulk', 'submitted_at'];

    protected function casts(): array
    {
        return [
            'is_bulk' => 'boolean',
            'due_date' => 'datetime',
            'submitted_at' => 'datetime',
        ];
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

    public function changes(): HasMany
    {
        return $this->hasMany(OrderChange::class)->orderByDesc('id');
    }

    public function isReadyForProduction(): bool
    {
        $this->loadMissing('items');

        return ! in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_COMPLETED], true)
            && $this->items->isNotEmpty()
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

    /**
     * Validate items, business ownership, and quantity bounds, then submit the order.
     */
    public function submit(): bool
    {
        return DB::transaction(function (): bool {
            $locked = self::lockForUpdate()->with('items.variant.product')->findOrFail($this->id);

            if ($locked->status === self::STATUS_CANCELLED || $locked->status === self::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'status' => 'Completed or cancelled orders cannot be submitted.',
                ]);
            }

            if ($locked->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'An order must contain at least one item before submission.',
                ]);
            }

            foreach ($locked->items as $index => $item) {
                $variant = $item->variant;
                if ($variant === null || $variant->product === null) {
                    throw ValidationException::withMessages([
                        "items.$index.product_variant_id" => 'Order item references an unavailable product option.',
                    ]);
                }

                if ($variant->product->printing_business_id !== $locked->printing_business_id) {
                    throw ValidationException::withMessages([
                        "items.$index.product_variant_id" => 'All items in an order must belong to the selected printing business.',
                    ]);
                }

                $maxAllowed = $locked->is_bulk ? max(1000000, $variant->max_quantity) : $variant->max_quantity;
                if ($item->quantity < $variant->min_quantity || $item->quantity > $maxAllowed) {
                    throw ValidationException::withMessages([
                        "items.$index.quantity" => sprintf(
                            'Quantity for %s (%s) must be between %d and %d.',
                            $variant->product->name,
                            $variant->size,
                            $variant->min_quantity,
                            $maxAllowed,
                        ),
                    ]);
                }
            }

            $locked->update([
                'status' => self::STATUS_SUBMITTED,
                'submitted_at' => $locked->submitted_at ?? now(),
            ]);

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        }, 3);
    }

    /**
     * Record a controlled pending change request without mutating the order until staff approve.
     *
     * @param  array<string, mixed>  $proposedChange
     */
    public function requestChange(User $actor, array $proposedChange, ?OrderItem $item = null): OrderChange
    {
        $impact = OrderChange::assessImpact($this, $item, $proposedChange);

        $change = new OrderChange([
            'proposed_change' => $proposedChange,
            'impact_summary' => $impact,
            'decision' => OrderChange::DECISION_PENDING,
        ]);
        $change->order()->associate($this);
        $change->orderItem()->associate($item);
        $change->requester()->associate($actor);
        $change->save();

        $staff = User::where('managed_business_id', $this->printing_business_id)
            ->whereIn('role', [User::ROLE_SALES_STAFF, User::ROLE_BUSINESS_ADMIN])
            ->where('id', '!=', $actor->id)
            ->get();

        $recipients = $staff;
        if ($actor->id !== $this->user_id && $this->customer !== null) {
            $recipients = $recipients->push($this->customer);
        }

        $recipients = $recipients->unique('id')->values();
        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new OrderChangeStatusNotification($change, 'submitted', $actor));
        }

        return $change;
    }

    public function indicativeTotal(): float
    {
        $this->loadMissing('items');

        return round((float) $this->items->sum(
            fn (OrderItem $item): float => $item->lineSubtotal() ?? 0.0
        ), 2);
    }

    public function hasUnpricedItems(): bool
    {
        $this->loadMissing('items');

        return $this->items->contains(fn (OrderItem $item): bool => $item->unit_price_snapshot === null);
    }
}
