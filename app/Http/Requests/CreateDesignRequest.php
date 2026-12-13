<?php

namespace App\Http\Requests;

use App\Models\ProductVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CreateDesignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:120'],
            'design_template_id' => ['nullable', 'integer', 'exists:design_templates,id'],
            'product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $variantId = $this->input('product_variant_id');
            if ($variantId !== null && $variantId !== '') {
                $variant = ProductVariant::with('product')->find($variantId);
                if ($variant === null || $variant->product?->status !== 'published') {
                    $validator->errors()->add('product_variant_id', 'Choose a published product option.');
                }
            }
        }];
    }
}
