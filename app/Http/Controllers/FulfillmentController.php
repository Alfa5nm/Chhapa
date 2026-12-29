<?php

namespace App\Http\Controllers;

use App\Http\Requests\HandoverRequest;
use App\Models\Fulfillment;
use App\Models\FulfillmentLine;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FulfillmentController
{
    public function index(Request $request)
    {
        $user = $request->user();
        $orders = $user->hasRole(User::ROLE_CUSTOMER)
            ? $user->orders()
            : $user->managedBusiness->orders();

        return view('dispatch.index', [
            'orders' => $orders->with(['business', 'customer'])->withCount('items')->latest('id')->paginate(15),
        ]);
    }

    public function show(Order $order)
    {
        $order->load(['items.variant.product', 'items.fulfillmentLines', 'fulfillments.lines.orderItem.variant.product']);
        $items = [];
        foreach ($order->items as $item) {
            $item->setRelation('order', $order);
            $accepted = $item->acceptedProducedQuantity();
            $items[] = [
                'accepted' => $accepted,
                'item' => $item,
                'delivered' => $item->fulfillmentLines->sum('quantity'),
                'remaining' => FulfillmentLine::remainingQuantity($item),
                'ready' => FulfillmentLine::readyQuantity($item, $accepted),
            ];
        }

        return view('dispatch.fulfillments', compact('order', 'items'));
    }

    public function store(HandoverRequest $request, Order $order)
    {
        Fulfillment::confirmHandover($order, $request->user(), $request->validated(), $request->file('proof'));

        return to_route('fulfillments.show', $order)->with('success', 'Handover recorded.');
    }

    public function download(Order $order, FulfillmentLine $line)
    {
        abort_unless($line->fulfillment->order_id === $order->id, 403);
        abort_unless($line->proof_path && Storage::disk('local')->exists($line->proof_path), 404);

        return Storage::disk('local')->download($line->proof_path);
    }
}
