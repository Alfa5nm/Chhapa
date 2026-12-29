<?php

namespace App\Http\Requests;

use App\Models\OrderChange;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DecideOrderChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $orderChange = $this->route('orderChange');

        return $orderChange instanceof OrderChange
            && Gate::allows('decideChange', $orderChange->order);
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([OrderChange::DECISION_APPROVED, OrderChange::DECISION_REJECTED])],
            'decision_notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
