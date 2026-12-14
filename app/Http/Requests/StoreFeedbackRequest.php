<?php

namespace App\Http\Requests;

use App\Models\DesignFeedback;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order && Gate::allows('commentOnFeedback', $order);
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:1', 'max:2000'],
            'layout_flags' => ['nullable', 'array'],
            'layout_flags.*' => ['string', Rule::in(array_keys(DesignFeedback::LAYOUT_FLAGS))],
            'include_auto_warnings' => ['nullable', 'boolean'],
        ];
    }
}
