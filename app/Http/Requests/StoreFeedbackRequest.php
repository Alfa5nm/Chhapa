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

        if (! ($order instanceof Order) || Gate::denies('commentOnFeedback', $order)) {
            return false;
        }

        $hasFlags = array_filter((array) $this->input('layout_flags', []), static fn ($v) => $v !== null && $v !== '') !== [];
        if (($hasFlags || $this->boolean('include_auto_warnings')) && Gate::denies('reviewArtwork', $order)) {
            return false;
        }

        return true;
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
