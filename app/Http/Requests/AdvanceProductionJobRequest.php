<?php

namespace App\Http\Requests;

use App\Models\ProductionJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AdvanceProductionJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        $job = $this->route('job');

        return $job instanceof ProductionJob && Gate::allows('update', $job);
    }

    public function rules(): array
    {
        return [
            'state' => ['required', Rule::in(ProductionJob::STATES)],
        ];
    }
}
