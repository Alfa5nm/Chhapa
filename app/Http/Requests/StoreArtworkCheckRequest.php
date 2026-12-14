<?php

namespace App\Http\Requests;

use App\Models\ArtworkCheck;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreArtworkCheckRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order && Gate::allows('reviewArtwork', $order);
    }

    public function rules(): array
    {
        $rules = [
            'result' => ['nullable', Rule::in(ArtworkCheck::RESULTS)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'checks' => ['nullable', 'array'],
        ];

        foreach (array_keys(ArtworkCheck::CHECK_LABELS) as $key) {
            $rules["checks.$key"] = ['nullable', 'array'];
            $rules["checks.$key.status"] = ['nullable', Rule::in(ArtworkCheck::CHECK_STATUSES)];
            $rules["checks.$key.message"] = ['nullable', 'string', 'max:500'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (!$this->filled('result') && !$this->filled('checks')) {
                $validator->errors()->add('result', 'Provide preflight check statuses or an overall preflight result.');
            }
        }];
    }
}
