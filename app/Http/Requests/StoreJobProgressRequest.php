<?php

namespace App\Http\Requests;

use App\Models\JobProgress;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreJobProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        $job = $this->route('job');

        return $this->user() !== null && $job !== null && Gate::allows('recordProgress', $job);
    }

    public function rules(): array
    {
        return [
            'workflow_step_id' => ['required', 'integer', 'exists:workflow_steps,id'],
            'state' => ['required', Rule::in(JobProgress::STATES)],
            'completed_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
