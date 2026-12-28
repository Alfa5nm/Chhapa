<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

    public static function readyQuantity(OrderItem $item): int
    {
        if (! $item->order->isApprovedForDispatch() || ! Schema::hasTable('quality_checks')) {
            return 0;
        }

        $accepted = DB::table('quality_checks')
            ->join('production_jobs', 'production_jobs.id', '=', 'quality_checks.production_job_id')
            ->where('production_jobs.order_item_id', $item->id)
            ->where('production_jobs.printing_business_id', $item->order->printing_business_id)
            ->where('production_jobs.state', '!=', ProductionJob::STATE_CANCELLED)
            ->sum('quality_checks.accepted_qty');

        $limit = min($item->quantity, $accepted);

        return max(0, $limit - $item->fulfillmentLines->sum('quantity'));
    }
}
