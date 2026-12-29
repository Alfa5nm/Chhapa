<?php

namespace App\Http\Requests;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SendProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order && Gate::allows('reviewArtwork', $order);
    }

    public function rules(): array
    {
        return [
            'review' => ['sometimes', 'boolean'],
            'proof_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
