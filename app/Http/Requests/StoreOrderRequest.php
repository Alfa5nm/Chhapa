<?php

namespace App\Http\Requests;

use App\Models\ArtworkVersion;
use App\Models\DesignProject;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && Gate::allows('create', Order::class);
    }

    public function rules(): array
    {
        return [
            'printing_business_id' => ['required', 'integer', 'exists:printing_businesses,id'],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_bulk_order' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:25'],
            'items.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.specifications' => ['nullable', 'string', 'max:1000'],
            'items.*.due_date' => ['nullable', 'date', 'after_or_equal:today'],
            'items.*.design_project_id' => ['nullable', 'integer', 'exists:design_projects,id'],
            'items.*.artwork_version_id' => ['nullable', 'integer', 'exists:artwork_versions,id'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $user = $this->user();
            $businessId = $this->integer('printing_business_id');
            $isBulk = $this->boolean('is_bulk_order');
            $items = $this->input('items', []);

            $variantIds = array_unique(array_map(fn ($row) => (int) ($row['product_variant_id'] ?? 0), $items));
            $variants = ProductVariant::with('product')->whereIn('id', $variantIds)->get()->keyBy('id');

            $ownedProjectIds = DesignProject::where('user_id', $user->id)->pluck('id')->all();

            foreach ($items as $index => $row) {
                $variant = $variants->get((int) ($row['product_variant_id'] ?? 0));
                if ($variant === null || $variant->product === null || $variant->product->status !== 'published') {
                    $validator->errors()->add("items.$index.product_variant_id", 'Choose a published product option.');
                    continue;
                }

                if ($variant->product->printing_business_id !== $businessId) {
                    $validator->errors()->add("items.$index.product_variant_id", 'All items in one order must belong to the selected printing business.');
                }

                $qty = (int) ($row['quantity'] ?? 0);
                $maxAllowed = $isBulk ? max(1000000, $variant->max_quantity) : $variant->max_quantity;
                if ($qty < $variant->min_quantity || $qty > $maxAllowed) {
                    $validator->errors()->add(
                        "items.$index.quantity",
                        sprintf(
                            'Quantity for %s (%s) must be between %d and %d.',
                            $variant->product->name,
                            $variant->size,
                            $variant->min_quantity,
                            $maxAllowed,
                        )
                    );
                }

                $projectId = isset($row['design_project_id']) && $row['design_project_id'] !== ''
                    ? (int) $row['design_project_id']
                    : null;
                if ($projectId !== null && !in_array($projectId, $ownedProjectIds, true)) {
                    $validator->errors()->add("items.$index.design_project_id", 'You can only link your own design projects.');
                }

                $versionId = isset($row['artwork_version_id']) && $row['artwork_version_id'] !== ''
                    ? (int) $row['artwork_version_id']
                    : null;
                if ($versionId !== null) {
                    $version = ArtworkVersion::find($versionId);
                    if ($version === null || Gate::denies('view', $version)) {
                        $validator->errors()->add("items.$index.artwork_version_id", 'You do not have permission to link that artwork version.');
                    }
                }
            }
        }];
    }
}
