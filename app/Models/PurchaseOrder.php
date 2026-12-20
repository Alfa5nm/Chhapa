<?php

namespace App\Models;

use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseOrder extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_ORDERED = 'ordered';
    public const STATUS_PARTIALLY_RECEIVED = 'partially_received';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_ORDERED,
        self::STATUS_PARTIALLY_RECEIVED,
        self::STATUS_RECEIVED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = ['supplier_id', 'status', 'ordered_at'];

    protected function casts(): array
    {
        return [
            'supplier_id' => 'integer',
            'ordered_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(PrintingBusiness::class, 'printing_business_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseLine::class)->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isReceivable(): bool
    {
        return in_array($this->status, [self::STATUS_ORDERED, self::STATUS_PARTIALLY_RECEIVED], true);
    }

    public function totalCost(): float
    {
        $this->loadMissing('lines');

        return round((float) $this->lines->sum(fn (PurchaseLine $line): float => $line->lineTotal()), 2);
    }

    public function submit(): bool
    {
        return DB::transaction(function (): bool {
            $locked = self::lockForUpdate()->with('lines')->findOrFail($this->id);
            if ($locked->status !== self::STATUS_DRAFT) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft purchase orders can be submitted.',
                ]);
            }

            if ($locked->lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'lines' => 'Add at least one material line before submitting a purchase order.',
                ]);
            }

            $locked->update([
                'status' => self::STATUS_ORDERED,
                'ordered_at' => $locked->ordered_at ?? now(),
            ]);

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        }, 3);
    }

    public function cancel(): bool
    {
        return DB::transaction(function (): bool {
            $locked = self::lockForUpdate()->with('lines')->findOrFail($this->id);
            if (!in_array($locked->status, [self::STATUS_DRAFT, self::STATUS_ORDERED], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft or unreceived ordered purchase orders can be cancelled.',
                ]);
            }

            if ($locked->lines->contains(fn (PurchaseLine $line): bool => $line->received_quantity > 0.0001)) {
                throw ValidationException::withMessages([
                    'status' => 'A purchase order with received stock cannot be cancelled.',
                ]);
            }

            $locked->update(['status' => self::STATUS_CANCELLED]);
            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        }, 3);
    }

    /**
     * Confirm partial or full received quantities on an ordered PO and post receipt movements atomically.
     *
     * @param  array<int|string, float|int|string>  $lineQuantities  Map of purchase_line_id => received quantity now
     */
    public function confirmReceipt(
        array $lineQuantities,
        User $actor,
        ?InventoryService $inventoryService = null,
    ): bool {
        $service = $inventoryService ?? app(InventoryService::class);

        return DB::transaction(function () use ($lineQuantities, $actor, $service): bool {
            $locked = self::lockForUpdate()->with(['supplier', 'lines.material'])->findOrFail($this->id);

            if (!$locked->isReceivable()) {
                throw ValidationException::withMessages([
                    'status' => 'Receipts can only be confirmed on ordered or partially received purchase orders.',
                ]);
            }

            $linesById = $locked->lines->keyBy('id');
            $receivedAny = false;

            foreach ($lineQuantities as $lineId => $rawQty) {
                $qty = round((float) $rawQty, 3);
                if ($qty <= 0) {
                    continue;
                }

                $line = $linesById->get((int) $lineId);
                if ($line === null) {
                    throw ValidationException::withMessages([
                        'quantities' => 'Invalid purchase line reference for this purchase order.',
                    ]);
                }

                $line->receive($qty);
                $service->postMovement(
                    material: $line->material,
                    actor: $actor,
                    type: InventoryMovement::TYPE_RECEIPT,
                    quantity: $qty,
                    reason: sprintf('PO #%d receipt from %s', $locked->id, $locked->supplier->name),
                );
                $receivedAny = true;
            }

            if (!$receivedAny) {
                throw ValidationException::withMessages([
                    'quantities' => 'Enter a positive received quantity for at least one line.',
                ]);
            }

            $allReceived = $locked->lines->every(
                fn (PurchaseLine $line): bool => $line->remainingQuantity() <= 0.0001
            );

            $locked->update([
                'status' => $allReceived ? self::STATUS_RECEIVED : self::STATUS_PARTIALLY_RECEIVED,
            ]);

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        }, 3);
    }
}
