<?php

namespace App\Http\Requests;

use App\Models\Material;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class StoreMaterialRequirementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage', PurchaseOrder::class);
    }

    public function rules(): array
    {
        return [
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'material_id' => ['required', 'integer', 'exists:materials,id'],
            'quantity_per_unit' => ['required', 'numeric', 'gt:0', 'max:100000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $businessId = $this->user()->managed_business_id;

            $variant = ProductVariant::with('product')->find($this->integer('product_variant_id'));
            if ($variant === null || $variant->product?->printing_business_id !== $businessId) {
                $validator->errors()->add('product_variant_id', 'Selected product variant does not belong to your business.');
            }

            $material = Material::find($this->integer('material_id'));
            if ($material === null || $material->printing_business_id !== $businessId) {
                $validator->errors()->add('material_id', 'Selected material does not belong to your business.');
            }
        }];
    }
}
