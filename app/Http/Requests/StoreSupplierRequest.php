<?php

namespace App\Http\Requests;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        $supplier = $this->route('supplier');
        if ($supplier instanceof Supplier) {
            return Gate::allows('update', $supplier);
        }

        return Gate::allows('manage', PurchaseOrder::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'supply_type' => ['required', 'string', Rule::in(Supplier::SUPPLY_TYPES)],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['required', 'string', 'email:rfc', 'max:150'],
            'location' => ['required', 'string', 'min:2', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $phone = (string) $this->input('phone', '');
            if (!$validator->errors()->has('phone') && !Supplier::isValidPhone($phone)) {
                $validator->errors()->add('phone', 'Enter a valid phone number (8 to 15 digits, optional leading +, spaces or hyphens).');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $businessId = $this->user()->managed_business_id;
            $name = trim((string) $this->input('name'));
            $current = $this->route('supplier');

            $duplicate = Supplier::where('printing_business_id', $businessId)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->when($current instanceof Supplier, fn ($q) => $q->where('id', '!=', $current->id))
                ->exists();

            if ($duplicate) {
                $validator->errors()->add('name', 'A supplier with this name already exists for your business.');
            }
        }];
    }
}
