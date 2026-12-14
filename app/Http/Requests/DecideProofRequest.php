<?php

namespace App\Http\Requests;

use App\Models\Order;
use App\Models\ProofApproval;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DecideProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order && Gate::allows('approveProof', $order);
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([
                ProofApproval::DECISION_APPROVED,
                ProofApproval::DECISION_REJECTED,
            ])],
            'customer_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
