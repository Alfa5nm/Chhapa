<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use LogicException;

class Invoice extends Model
{
    protected $fillable = ['printing_business_id', 'invoice_number', 'issued_by', 'issued_at'];
    protected $casts = ['issued_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(function (Invoice $invoice) {
            if ($invoice->isDirty(['order_id', 'printing_business_id', 'invoice_number', 'issued_at', 'issued_by'])) {
                throw new LogicException('Issued invoice details cannot be changed.');
            }
        });
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function lines()
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class)->orderByDesc('paid_at')->orderByDesc('id');
    }

    public function paymentStatus(): string
    {
        $paid = $this->paidAmount();
        $balance = $this->outstandingBalance();

        if ($balance <= 0.0) {
            return 'paid';
        }

        if ($paid > 0.0) {
            return 'partial';
        }

        return 'unpaid';
    }

    public function total(): float
    {
        $lines = $this->lines()->get();

        return round($lines->sum(fn (InvoiceLine $line) => $line->subtotal()), 2);
    }

    public function outstandingBalance(): float
    {
        return round($this->total() - $this->paidAmount(), 2);
    }

    public function paidAmount(): float
    {
        if (! Schema::hasTable('payments')) {
            return 0;
        }

        $payments = DB::table('payments')->where('invoice_id', $this->id)
            ->where('printing_business_id', $this->printing_business_id);
        if (Schema::hasColumn('payments', 'status')) {
            $payments->where('status', 'posted');
        }

        return (float) $payments->sum('amount');
    }

    public static function issue(Order $order, User $staff): self
    {
        return DB::transaction(function () use ($order, $staff) {
            $order = Order::with('items.variant.product')->lockForUpdate()->findOrFail($order->id);
            if (! $order->isApprovedForDispatch() || $order->items->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'An approved order with items is required.']);
            }
            if ($order->invoice()->exists()) {
                throw ValidationException::withMessages(['order' => 'This order already has a final invoice.']);
            }

            $invoice = $order->invoice()->create([
                'printing_business_id' => $order->printing_business_id,
                'invoice_number' => sprintf('INV-%06d', $order->id),
                'issued_by' => $staff->id,
                'issued_at' => now(),
            ]);

            foreach ($order->items as $item) {
                $product = $item->variant->product;
                $price = $item->unit_price_snapshot;
                if ($price === null || $price < 0 || $product->printing_business_id !== $order->printing_business_id) {
                    throw ValidationException::withMessages(['order' => 'Check the product and price for item #'.$item->id.'.']);
                }

                $invoice->lines()->create([
                    'user_id' => $staff->id,
                    'order_item_id' => $item->id,
                    'description' => $product->name.' · '.$item->variant->size,
                    'quantity' => $item->quantity,
                    'unit_price' => $price,
                ]);
            }

            $invoice->includeApprovedChanges($staff);
            if ($invoice->total() < 0) {
                throw ValidationException::withMessages(['order' => 'Discounts exceed the invoice total.']);
            }

            return $invoice;
        });
    }

    private function includeApprovedChanges(User $staff): void
    {
        $changes = $this->order->changes()->where('decision', OrderChange::DECISION_APPROVED)->get();

        foreach ($changes as $change) {
            // Approved quantities are already reflected in each order item.
            $amount = $change->proposed_change['adjustment'] ?? null;
            if ($amount === null) {
                continue;
            }
            if ($change->order_item_id && ! $this->order->items->contains($change->order_item_id)) {
                throw ValidationException::withMessages(['order' => 'A change belongs to another order.']);
            }
            validator(['amount' => $amount], ['amount' => 'required|numeric|decimal:0,2'])->validate();
            $this->recordAdjustment($staff, $amount, 'Approved change #'.$change->id, $change->order_item_id);
        }
    }

    public function adjust(User $staff, string $amount, string $reason): void
    {
        if ((float) $amount === 0.0) {
            throw ValidationException::withMessages(['amount' => 'Enter a charge or discount other than zero.']);
        }

        DB::transaction(function () use ($staff, $amount, $reason) {
            $invoice = self::lockForUpdate()->findOrFail($this->id);
            if (round($invoice->outstandingBalance() + $amount, 2) < 0) {
                throw ValidationException::withMessages(['amount' => 'The discount exceeds the unpaid balance.']);
            }
            $invoice->recordAdjustment($staff, $amount, $reason);
        });
    }

    private function recordAdjustment(User $staff, string $amount, string $reason, ?int $itemId = null): void
    {
        $this->lines()->create([
            'user_id' => $staff->id,
            'order_item_id' => $itemId,
            'description' => $reason,
            'quantity' => 0,
            'unit_price' => 0,
            'adjustment' => $amount,
        ]);
    }
}
