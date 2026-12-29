<?php

namespace App\Http\Controllers;

use App\Http\Requests\DecideOrderChangeRequest;
use App\Http\Requests\StoreOrderChangeRequest;
use App\Models\ArtworkVersion;
use App\Models\DesignProject;
use App\Models\Order;
use App\Models\OrderChange;
use App\Models\OrderItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ChangeRequestController
{
    public function queue(Request $request): View
    {
        Gate::authorize('viewChangeQueue', Order::class);
        $business = $request->user()->managedBusiness;

        $changes = OrderChange::with([
            'order.customer',
            'orderItem.variant.product',
            'requester',
            'reviewer',
        ])
            ->whereHas('order', fn ($query) => $query->where('printing_business_id', $business->id))
            ->orderByRaw("CASE WHEN decision = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->paginate(20);

        return view('orders.queue', [
            'business' => $business,
            'changes' => $changes,
        ]);
    }

    public function index(Request $request, Order $order): View
    {
        Gate::authorize('view', $order);

        $order->load([
            'customer',
            'business',
            'items.variant.product',
            'items.designProject',
            'items.artworkVersion',
            'changes.requester',
            'changes.reviewer',
            'changes.orderItem.variant.product',
        ]);

        $customerProjects = DesignProject::where('user_id', $order->user_id)->orderByDesc('updated_at')->get();
        $customerVersions = ArtworkVersion::where('user_id', $order->user_id)
            ->orWhereHas('project', fn ($q) => $q->where('user_id', $order->user_id))
            ->orWhereHas('orderItem', fn ($q) => $q->where('order_id', $order->id))
            ->orderByDesc('id')
            ->get();

        return view('orders.changes', [
            'order' => $order,
            'projects' => $customerProjects,
            'artworkVersions' => $customerVersions,
            'canRequestChange' => Gate::allows('requestChange', $order),
            'canDecideChange' => Gate::allows('decideChange', $order),
        ]);
    }

    public function store(StoreOrderChangeRequest $request, Order $order): RedirectResponse
    {
        $data = $request->validated();
        $item = isset($data['order_item_id']) && $data['order_item_id'] !== ''
            ? OrderItem::findOrFail((int) $data['order_item_id'])
            : null;

        $proposed = ['reason' => trim((string) $data['reason'])];
        if (isset($data['quantity']) && $data['quantity'] !== '') {
            $proposed['quantity'] = (int) $data['quantity'];
        }
        if (isset($data['due_date']) && $data['due_date'] !== '') {
            $proposed['due_date'] = (string) $data['due_date'];
        }
        if (isset($data['design_project_id']) && $data['design_project_id'] !== '') {
            $proposed['design_project_id'] = (int) $data['design_project_id'];
        }
        if (isset($data['artwork_version_id']) && $data['artwork_version_id'] !== '') {
            $proposed['artwork_version_id'] = (int) $data['artwork_version_id'];
        }

        $change = $order->requestChange($request->user(), $proposed, $item);

        return to_route('orders.changes.index', $order)
            ->with('success', 'Change request #'.$change->id.' submitted for staff review. Order values remain unchanged until approved.');
    }

    public function decide(DecideOrderChangeRequest $request, OrderChange $orderChange): RedirectResponse
    {
        $data = $request->validated();
        $notes = $data['decision_notes'] ?? null;

        if ($data['decision'] === OrderChange::DECISION_APPROVED) {
            $orderChange->approve($request->user(), $notes);
            $message = 'Approved change request #'.$orderChange->id.' and updated the order.';
        } else {
            $orderChange->reject($request->user(), $notes);
            $message = 'Rejected change request #'.$orderChange->id.'. Order values remain unchanged.';
        }

        return to_route('orders.changes.index', $orderChange->order_id)
            ->with('success', $message);
    }
}
