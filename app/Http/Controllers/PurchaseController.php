<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReceivePurchaseOrderRequest;
use App\Http\Requests\StoreMaterialRequirementRequest;
use App\Http\Requests\StorePurchaseOrderRequest;
use App\Http\Requests\StoreSupplierRequest;
use App\Models\MaterialRequirement;
use App\Models\ProductVariant;
use App\Models\PurchaseLine;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PurchaseController
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', PurchaseOrder::class);
        $business = $request->user()->managedBusiness;

        $suppliers = $business->suppliers()
            ->withCount('purchaseOrders')
            ->get();

        $materials = $business->materials()->get();

        $variants = ProductVariant::with('product')
            ->whereHas('product', fn ($query) => $query->where('printing_business_id', $business->id))
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();

        $purchaseOrders = $business->purchaseOrders()
            ->with(['supplier', 'lines.material'])
            ->paginate(15);

        $requirements = MaterialRequirement::with(['variant.product', 'material'])
            ->whereHas('material', fn ($query) => $query->where('printing_business_id', $business->id))
            ->orderBy('product_variant_id')
            ->orderBy('id')
            ->get();

        return view('purchasing.index', [
            'business' => $business,
            'suppliers' => $suppliers,
            'materials' => $materials,
            'variants' => $variants,
            'purchaseOrders' => $purchaseOrders,
            'requirements' => $requirements,
            'supplyTypes' => Supplier::SUPPLY_TYPES,
            'commonLocations' => Supplier::COMMON_LOCATIONS,
            'unitPresets' => PurchaseLine::UNIT_QUANTITY_PRESETS,
        ]);
    }

    public function storeSupplier(StoreSupplierRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $phone = trim($data['phone']);
        $email = trim($data['email']);

        $supplier = $request->user()->managedBusiness->suppliers()->create([
            'name' => trim($data['name']),
            'supply_type' => $data['supply_type'],
            'phone' => $phone,
            'email' => $email,
            'location' => trim($data['location']),
            'contact' => $phone.' · '.$email,
        ]);

        return to_route('purchasing.index')
            ->with('success', 'Added supplier "'.$supplier->name.'".');
    }

    public function updateSupplier(StoreSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $data = $request->validated();
        $supplier->name = trim($data['name']);
        $supplier->updateContactDetails(
            $data['phone'],
            $data['email'],
            $data['location'],
            $data['supply_type'],
        );

        return to_route('purchasing.index')
            ->with('success', 'Updated supplier "'.$supplier->name.'".');
    }

    public function storeOrder(StorePurchaseOrderRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $business = $request->user()->managedBusiness;

        $po = DB::transaction(function () use ($business, $data): PurchaseOrder {
            $po = $business->purchaseOrders()->create([
                'supplier_id' => (int) $data['supplier_id'],
                'status' => PurchaseOrder::STATUS_DRAFT,
            ]);

            $this->syncLines($po, $data['lines']);

            if (($data['action'] ?? 'draft') === 'submit') {
                $po->submit();
            }

            return $po;
        }, 3);

        $verb = $po->isDraft() ? 'Saved draft' : 'Submitted';

        return to_route('purchasing.index')
            ->with('success', $verb.' purchase order #'.$po->id.'.');
    }

    public function updateOrder(StorePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($purchaseOrder, $data): void {
            $locked = PurchaseOrder::lockForUpdate()->findOrFail($purchaseOrder->id);
            if (!$locked->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => 'Only draft purchase orders can be edited.',
                ]);
            }

            $locked->update(['supplier_id' => (int) $data['supplier_id']]);
            $this->syncLines($locked, $data['lines']);

            if (($data['action'] ?? 'draft') === 'submit') {
                $locked->submit();
            }
        }, 3);

        return to_route('purchasing.index')
            ->with('success', 'Updated purchase order #'.$purchaseOrder->id.'.');
    }

    public function submitOrder(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        Gate::authorize('update', $purchaseOrder);
        $purchaseOrder->submit();

        return to_route('purchasing.index')
            ->with('success', 'Submitted purchase order #'.$purchaseOrder->id.' to supplier.');
    }

    public function cancelOrder(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        Gate::authorize('update', $purchaseOrder);
        $purchaseOrder->cancel();

        return to_route('purchasing.index')
            ->with('success', 'Cancelled purchase order #'.$purchaseOrder->id.'.');
    }

    public function receiveOrder(
        ReceivePurchaseOrderRequest $request,
        PurchaseOrder $purchaseOrder,
        InventoryService $service,
    ): RedirectResponse {
        $purchaseOrder->confirmReceipt(
            $request->validated('quantities'),
            $request->user(),
            $service,
        );

        $statusLabel = $purchaseOrder->status === PurchaseOrder::STATUS_RECEIVED
            ? 'fully received'
            : 'partially received (PO remains open)';

        return to_route('purchasing.index')
            ->with('success', 'Confirmed receipt on PO #'.$purchaseOrder->id.' — '.$statusLabel.'.');
    }

    public function storeRequirement(StoreMaterialRequirementRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $requirement = MaterialRequirement::updateOrCreate(
            [
                'product_variant_id' => (int) $data['product_variant_id'],
                'material_id' => (int) $data['material_id'],
            ],
            [
                'quantity_per_unit' => round((float) $data['quantity_per_unit'], 3),
            ],
        );

        $requirement->load(['variant.product', 'material']);

        return to_route('purchasing.index')
            ->with('success', sprintf(
                'Saved material rule: %s (%s) requires %s %s of %s per unit.',
                $requirement->variant->product->name,
                $requirement->variant->size,
                rtrim(rtrim(number_format($requirement->quantity_per_unit, 3, '.', ''), '0'), '.'),
                $requirement->material->unit,
                $requirement->material->name,
            ));
    }

    public function destroyRequirement(MaterialRequirement $requirement): RedirectResponse
    {
        Gate::authorize('delete', $requirement);
        $requirement->delete();

        return to_route('purchasing.index')
            ->with('success', 'Removed variant material requirement.');
    }

    /**
     * @param  list<array{material_id: int|string, ordered_quantity: float|int|string, unit_cost: float|int|string}>  $lines
     */
    private function syncLines(PurchaseOrder $purchaseOrder, array $lines): void
    {
        $purchaseOrder->lines()->delete();

        $rows = array_map(fn (array $line): array => [
            'material_id' => (int) $line['material_id'],
            'ordered_quantity' => round((float) $line['ordered_quantity'], 3),
            'received_quantity' => 0,
            'unit_cost' => round((float) $line['unit_cost'], 2),
        ], $lines);

        $purchaseOrder->lines()->createMany($rows);
    }
}
