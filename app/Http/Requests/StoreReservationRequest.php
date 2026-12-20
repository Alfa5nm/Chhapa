<?php

namespace App\Http\Requests;

use App\Models\Material;
use App\Models\OrderItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class StoreReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user() === null || !Gate::allows('viewAny', Material::class)) {
            return false;
        }

        $materialId = $this->input('material_id');
        if ($materialId !== null && $materialId !== '' && is_numeric($materialId)) {
            $material = Material::find((int) $materialId);
            if ($material !== null) {
                return Gate::allows('reserve', $material);
            }
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'material_id' => ['required', 'integer', 'exists:materials,id'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'production_job_id' => ['nullable', 'integer', 'min:1'],
            'order_item_id' => ['nullable', 'integer', 'exists:order_items,id'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $orderItemId = $this->input('order_item_id');
            if ($orderItemId !== null && $orderItemId !== '') {
                $item = OrderItem::with('order')->find($orderItemId);
                if ($item === null || !$this->user()->belongsToBusiness($item->order->printing_business_id)) {
                    $validator->errors()->add('order_item_id', 'That order item does not belong to your business.');
                }
            }
        }];
    }
}
