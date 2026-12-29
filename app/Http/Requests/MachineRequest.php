<?php

namespace App\Http\Requests;

use App\Models\Machine;
use App\Models\PrintingCapability;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MachineRequest extends FormRequest
{
    public function rules(): array
    {
        return match ($this->route()->getName()) {
            'machines.store' => [
                'name' => ['required', 'string', 'max:100',
                    Rule::unique('machines')->where('printing_business_id', $this->user()->managed_business_id)],
            ],
            'machines.status' => ['status' => ['required', Rule::in(Machine::STATUSES)]],
            'machines.capability' => [
                'method' => ['required', Rule::in(PrintingCapability::methods())],
                'max_width' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,999999.99'],
                'max_height' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,999999.99'],
            ],
            'machines.maintenance', 'machines.reschedule' => [
                'timezone' => ['sometimes', 'in:Asia/Dhaka'],
                'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
                'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
                'reason' => ['required', 'string', 'max:255'],
            ],
        };
    }
}
