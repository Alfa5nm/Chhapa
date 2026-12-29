<?php

namespace App\Http\Requests;

use App\Models\CatalogueOptions;
use App\Models\Product;
use App\Models\WorkflowTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WorkflowRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage-equipment', $this->route('workflow'));
    }

    public function rules(): array
    {
        $product = Product::find($this->integer('product_id'));
        if ($product) {
            abort_unless($this->user()->can('manage-equipment', $product), 403);
        }
        $workflow = $this->route('workflow');
        $stepIds = $workflow?->steps()->pluck('id')->all() ?? [];
        $methods = array_keys(CatalogueOptions::CATEGORIES[$product?->category]['methods'] ?? []);

        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'name' => ['required', 'string', 'max:100'],
            'printing_method' => ['required', 'string', Rule::in($methods),
                Rule::exists('product_variants', 'method')->where('product_id', $product?->id),
                Rule::unique('workflow_templates')->where('product_id', $product?->id)->ignore($workflow?->id)],
            'steps' => ['required', 'array', 'min:1', 'max:'.WorkflowTemplate::MAX_STEPS],
            'steps.*.id' => ['nullable', 'integer', 'distinct', Rule::in($stepIds)],
            'steps.*.name' => ['required', 'string', 'distinct:ignore_case', 'max:100'],
            'steps.*.required' => ['sometimes', 'boolean'],
        ];
    }
}
