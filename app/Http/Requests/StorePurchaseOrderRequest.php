<?php

namespace App\Http\Requests;

use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class StorePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $purchaseOrder = $this->route('purchaseOrder');
        if ($purchaseOrder instanceof PurchaseOrder) {
            return Gate::allows('update', $purchaseOrder);
        }

        return Gate::allows('manage', PurchaseOrder::class);
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'action' => ['nullable', 'in:draft,submit'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.material_id' => ['required', 'integer', 'exists:materials,id'],
            'lines.*.ordered_quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0', 'max:10000000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $businessId = $this->user()->managed_business_id;
            $supplier = Supplier::find($this->integer('supplier_id'));
            if ($supplier === null || $supplier->printing_business_id !== $businessId) {
                $validator->errors()->add('supplier_id', 'Selected supplier does not belong to your business.');
            }

            $ownedMaterialIds = Material::where('printing_business_id', $businessId)->pluck('id')->all();
            $seenMaterials = [];

            foreach ($this->input('lines', []) as $index => $line) {
                $materialId = (int) ($line['material_id'] ?? 0);
                if (!in_array($materialId, $ownedMaterialIds, true)) {
                    $validator->errors()->add("lines.$index.material_id", 'Selected material does not belong to your business.');
                    continue;
                }

                if (isset($seenMaterials[$materialId])) {
                    $validator->errors()->add("lines.$index.material_id", 'Each material may appear only once per purchase order.');
                }
                $seenMaterials[$materialId] = true;
            }
        }];
    }
}
