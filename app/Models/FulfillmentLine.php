<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FulfillmentLine extends Model
{
    protected $fillable = ['order_item_id', 'quantity', 'proof_path'];

    public function fulfillment()
    {
        return $this->belongsTo(Fulfillment::class);
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    public static function remainingQuantity(OrderItem $item): int
    {
        return max(0, $item->quantity - $item->fulfillmentLines->sum('quantity'));
    }

    public static function readyQuantity(OrderItem $item, ?int $accepted = null): int
    {
        if (! $item->order->isApprovedForDispatch()) {
            return 0;
        }

        $limit = min($item->quantity, $accepted ?? $item->acceptedProducedQuantity());

        return max(0, $limit - $item->fulfillmentLines->sum('quantity'));
    }
}
