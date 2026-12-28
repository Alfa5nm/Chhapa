<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InvoiceAdjustmentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'between:-99999999.99,99999999.99'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
