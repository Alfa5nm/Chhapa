<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InvoiceAdjustmentRequest extends FormRequest
{
    public function signedAmount(): string
    {
        $amount = $this->validated('amount');
        if (! $this->has('kind')) {
            return $amount;
        }

        return ($this->validated('kind') === 'discount' ? '-' : '').$amount;
    }

    public function rules(): array
    {
        return [
            'kind' => ['sometimes', 'in:discount,charge'],
            'amount' => ['required', 'numeric', 'decimal:0,2', $this->has('kind') ? 'between:0.01,99999999.99' : 'between:-99999999.99,99999999.99'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
