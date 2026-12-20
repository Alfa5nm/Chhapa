<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInventoryMovementRequest;
use App\Http\Requests\StoreMaterialRequest;
use App\Models\InventoryMovement;
use App\Models\Material;
use App\Models\MaterialReservation;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class InventoryController
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Material::class);
        $user = $request->user();
        $business = $user->managedBusiness;

        $materials = $business->materials()
            ->withSum('movements as on_hand_sum', 'quantity')
            ->withSum([
                'reservations as active_reserved_sum' => fn ($query) => $query->where('status', MaterialReservation::STATUS_ACTIVE),
            ], 'quantity')
            ->get();

        $movements = InventoryMovement::with(['material', 'recorder'])
            ->whereHas('material', fn ($query) => $query->where('printing_business_id', $business->id))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(20);

        return view('inventory.ledger', [
            'business' => $business,
            'materials' => $materials,
            'movements' => $movements,
            'units' => Material::UNITS,
            'types' => InventoryMovement::TYPES,
            'canMutateInventory' => Gate::allows('create', Material::class),
        ]);
    }

    public function storeMaterial(StoreMaterialRequest $request): RedirectResponse
    {
        $material = $request->user()->managedBusiness->materials()->create($request->validated());

        return to_route('inventory.index')
            ->with('success', 'Added material "'.$material->name.'" ('.$material->unit.').');
    }

    public function storeMovement(StoreInventoryMovementRequest $request, InventoryService $service): RedirectResponse
    {
        $data = $request->validated();
        $material = Material::findOrFail($data['material_id']);
        Gate::authorize('recordMovement', $material);

        $movement = $service->postMovement(
            material: $material,
            actor: $request->user(),
            type: $data['type'],
            quantity: (float) $data['quantity'],
            reason: $data['reason'],
            productionJobId: isset($data['production_job_id']) ? (int) $data['production_job_id'] : null,
        );

        return to_route('inventory.index')
            ->with('success', 'Recorded '.$movement->type.' movement for '.$material->name.'.');
    }
}
