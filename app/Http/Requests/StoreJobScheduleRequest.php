<?php

namespace App\Http\Requests;

use App\Models\ProductionJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreJobScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', ProductionJob::class);
    }

    public function rules(): array
    {
        return [
            'order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'workflow_template_id' => ['required', 'integer', 'exists:workflow_templates,id'],
            'machine_id' => ['required', 'integer', 'exists:machines,id'],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'allow_late' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'materials' => ['nullable', 'array'],
            'materials.*.material_id' => ['nullable', 'integer', 'exists:materials,id'],
            'materials.*.quantity' => ['nullable', 'numeric', 'min:0.001'],
        ];
    }
}
