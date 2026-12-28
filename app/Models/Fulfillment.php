<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class Fulfillment extends Model
{
    protected $fillable = ['printing_business_id', 'user_id', 'method', 'handover_at'];
    protected $casts = ['handover_at' => 'datetime'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function lines()
    {
        return $this->hasMany(FulfillmentLine::class);
    }

    public static function confirmHandover(Order $order, User $staff, array $data, ?UploadedFile $proof): self
    {
        $path = null;
        try {
            return DB::transaction(function () use ($order, $staff, $data, $proof, &$path) {
                $order = Order::lockForUpdate()->findOrFail($order->id);
                $item = $order->items()->findOrFail($data['order_item_id']);
                $item->setRelation('order', $order);

                if (! $order->isApprovedForDispatch()) {
                    throw ValidationException::withMessages(['order' => 'The order is not approved for handover.']);
                }

                $ready = FulfillmentLine::readyQuantity($item);
                if ($data['quantity'] < 1 || $data['quantity'] > $ready) {
                    throw ValidationException::withMessages(['quantity' => "Only $ready units are ready for handover."]);
                }

                if ($proof) {
                    $path = $proof->store('handovers/'.$order->id, 'local');
                    if (! $path) {
                        throw ValidationException::withMessages(['proof' => 'The evidence could not be saved.']);
                    }
                }

                $handover = $order->fulfillments()->create([
                    'printing_business_id' => $order->printing_business_id,
                    'user_id' => $staff->id,
                    'method' => $data['method'],
                    'handover_at' => now(),
                ]);
                $handover->lines()->create([
                    'order_item_id' => $item->id,
                    'quantity' => $data['quantity'],
                    'proof_path' => $path,
                ]);

                return $handover;
            });
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }
}
