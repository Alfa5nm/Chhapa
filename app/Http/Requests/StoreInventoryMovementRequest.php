<?php

namespace App\Http\Requests;

use App\Models\InventoryMovement;
use App\Models\Material;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreInventoryMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }

        if (!$this->user()->hasRole(
            User::ROLE_BUSINESS_ADMIN,
            User::ROLE_INVENTORY_STAFF,
        ) || $this->user()->managed_business_id === null) {
            return false;
        }

        $materialId = $this->input('material_id');
        if ($materialId !== null && $materialId !== '' && is_numeric($materialId)) {
            $material = Material::find((int) $materialId);
            if ($material !== null) {
                return Gate::allows('recordMovement', $material);
            }
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'material_id' => ['required', 'integer', 'exists:materials,id'],
            'type' => ['required', Rule::in(InventoryMovement::TYPES)],
            'quantity' => ['required', 'numeric', 'min:-1000000', 'max:1000000', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
            'production_job_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
