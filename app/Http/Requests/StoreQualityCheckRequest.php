<?php

namespace App\Http\Requests;

use App\Models\QualityCheck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreQualityCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        $job = $this->route('job');

        return $this->user() !== null && $job !== null && Gate::allows('inspect', [QualityCheck::class, $job]);
    }

    public function rules(): array
    {
        return [
            'accepted_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'rejected_qty' => ['required', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reprint_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
