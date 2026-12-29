<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class WaiveQualityCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        $check = $this->route('qualityCheck');

        return $this->user() !== null && $check !== null && Gate::allows('waive', $check);
    }

    public function rules(): array
    {
        return [
            'waiver_notes' => ['required', 'string', 'max:500'],
        ];
    }
}
