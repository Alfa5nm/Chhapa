<?php

namespace App\Http\Requests;

use App\Models\Material;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && Gate::allows('create', Material::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        $uniqueName = Rule::unique('materials')
            ->where('printing_business_id', $this->user()?->managed_business_id);

        return [
            'name' => ['required', 'string', 'max:120', $uniqueName],
            'unit' => ['required', Rule::in(Material::UNITS)],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'This material already exists in your business inventory.',
        ];
    }
}
