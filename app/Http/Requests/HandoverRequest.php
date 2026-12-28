<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HandoverRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'order_item_id' => ['required', 'integer', Rule::exists('order_items', 'id')->where('order_id', $this->route('order')->id)],
            'method' => ['required', Rule::in(['pickup', 'delivery'])],
            'quantity' => ['required', 'integer', 'min:1'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];
    }
}
