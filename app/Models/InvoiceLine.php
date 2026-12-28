<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class InvoiceLine extends Model
{
    protected $fillable = ['order_item_id', 'user_id', 'description', 'quantity', 'unit_price', 'adjustment'];
    protected $casts = ['unit_price' => 'decimal:2', 'adjustment' => 'decimal:2'];

    protected static function booted(): void
    {
        $rejectEdit = function () {
            throw new LogicException('Record an adjustment instead of changing an issued line.');
        };
        static::updating($rejectEdit);
        static::deleting($rejectEdit);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function subtotal(): float
    {
        // Multiply in paisa so fractional taka do not accumulate rounding errors.
        $price = (int) round($this->unit_price * 100);
        $adjustment = (int) round($this->adjustment * 100);

        return ($this->quantity * $price + $adjustment) / 100;
    }
}
