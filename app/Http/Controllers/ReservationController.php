<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReservationRequest;
use App\Models\Material;
use App\Models\MaterialReservation;
use App\Models\OrderItem;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReservationController
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Material::class);
        $business = $request->user()->managedBusiness;
        $statusFilter = $request->query('status');

        $materials = $business->materials()
            ->withSum('movements as on_hand_sum', 'quantity')
            ->withSum([
                'reservations as active_reserved_sum' => fn ($query) => $query->where('status', MaterialReservation::STATUS_ACTIVE),
            ], 'quantity')
            ->get();

        $reservationsQuery = MaterialReservation::with(['material', 'creator', 'orderItem.variant.product'])
            ->whereHas('material', fn ($query) => $query->where('printing_business_id', $business->id))
            ->orderByDesc('id');

        if (is_string($statusFilter) && in_array($statusFilter, MaterialReservation::STATUSES, true)) {
            $reservationsQuery->where('status', $statusFilter);
        }

        $orderItems = OrderItem::with(['order', 'variant.product'])
            ->whereHas('order', fn ($query) => $query->where('printing_business_id', $business->id))
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return view('inventory.reservations', [
            'business' => $business,
            'materials' => $materials,
            'reservations' => $reservationsQuery->paginate(20)->withQueryString(),
            'orderItems' => $orderItems,
            'statuses' => MaterialReservation::STATUSES,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function store(StoreReservationRequest $request, InventoryService $service): RedirectResponse
    {
        $data = $request->validated();
        $material = Material::findOrFail($data['material_id']);
        Gate::authorize('reserve', $material);

        $orderItem = isset($data['order_item_id'])
            ? OrderItem::findOrFail($data['order_item_id'])
            : null;

        $reservation = $service->reserveForJob(
            material: $material,
            actor: $request->user(),
            quantity: (float) $data['quantity'],
            productionJobId: isset($data['production_job_id']) ? (int) $data['production_job_id'] : null,
            orderItem: $orderItem,
        );

        return to_route('reservations.index')
            ->with('success', 'Reserved '.rtrim(rtrim(number_format($reservation->quantity, 3, '.', ''), '0'), '.').' '.$material->unit.' of '.$material->name.'.');
    }

    public function release(MaterialReservation $reservation, InventoryService $service): RedirectResponse
    {
        $reservation->loadMissing('material');
        Gate::authorize('reserve', $reservation->material);

        $service->releaseReservation($reservation);

        return to_route('reservations.index')
            ->with('success', 'Released reservation #'.$reservation->id.' for '.$reservation->material->name.'.');
    }
}
