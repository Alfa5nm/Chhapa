<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ConsumeJobMaterialsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $job = $this->route('job');

        return $this->user() !== null && $job !== null && Gate::allows('consumeMaterials', $job);
    }

    public function rules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:500'],
            'materials' => ['nullable', 'array', 'max:20'],
            'materials.*.material_id' => ['nullable', 'integer', 'exists:materials,id'],
            'materials.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
        ];
    }
}
