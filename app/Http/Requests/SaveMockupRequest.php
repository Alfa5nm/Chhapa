<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SaveMockupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('configureMockup', $this->route('version'));
    }

    public function rules(): array
    {
        return [
            'printable_area_id' => ['required', 'integer', 'min:1'],
            'print_width' => ['sometimes', 'required', 'numeric', 'decimal:0,3', 'min:0.001'],
            'print_height' => ['sometimes', 'required', 'numeric', 'decimal:0,3', 'min:0.001'],
            'shirt_color' => ['sometimes', 'required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'x' => ['required', 'numeric', 'between:0,999999', 'decimal:0,6'],
            'y' => ['required', 'numeric', 'between:0,999999', 'decimal:0,6'],
            'scale' => ['required', 'numeric', 'between:0.01,10', 'decimal:0,6'],
            'rotation' => ['required', 'numeric', 'between:-180,180', 'decimal:0,6'],
        ];
    }
}
