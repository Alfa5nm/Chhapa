<?php

namespace App\Http\Requests;

use App\Models\ArtworkVersion;
use App\Models\DesignProject;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class StoreOrderChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order && Gate::allows('requestChange', $order);
    }

    public function rules(): array
    {
        return [
            'order_item_id' => ['nullable', 'integer', 'exists:order_items,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
            'design_project_id' => ['nullable', 'integer', 'exists:design_projects,id'],
            'artwork_version_id' => ['nullable', 'integer', 'exists:artwork_versions,id'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Order $order */
            $order = $this->route('order');
            $hasQuantity = $this->filled('quantity');
            $hasDueDate = $this->filled('due_date');
            $hasProject = $this->filled('design_project_id');
            $hasVersion = $this->filled('artwork_version_id');

            if (!$hasQuantity && !$hasDueDate && !$hasProject && !$hasVersion) {
                $validator->errors()->add('reason', 'Specify at least one change: quantity, due date, design project, or artwork version.');

                return;
            }

            $itemId = $this->filled('order_item_id') ? $this->integer('order_item_id') : null;
            if (($hasQuantity || $hasProject || $hasVersion) && $itemId === null) {
                $validator->errors()->add('order_item_id', 'Select an order item for quantity or artwork changes.');

                return;
            }

            $item = null;
            if ($itemId !== null) {
                $item = OrderItem::with('variant.product')->find($itemId);
                if ($item === null || $item->order_id !== $order->id) {
                    $validator->errors()->add('order_item_id', 'Selected order item does not belong to this order.');

                    return;
                }
            }

            if ($hasQuantity && $item !== null && $item->variant !== null) {
                $qty = $this->integer('quantity');
                $maxAllowed = $order->is_bulk ? max(1000000, $item->variant->max_quantity) : $item->variant->max_quantity;
                if ($qty < $item->variant->min_quantity || $qty > $maxAllowed) {
                    $validator->errors()->add(
                        'quantity',
                        sprintf(
                            'Quantity for %s (%s) must be between %d and %d.',
                            $item->variant->product?->name ?? 'item',
                            $item->variant->size,
                            $item->variant->min_quantity,
                            $maxAllowed,
                        )
                    );
                }
            }

            if ($hasProject) {
                $project = DesignProject::find($this->integer('design_project_id'));
                if ($project === null || $project->user_id !== $order->user_id) {
                    $validator->errors()->add('design_project_id', 'Selected design project does not belong to the order customer.');
                }
            }

            if ($hasVersion) {
                $version = ArtworkVersion::find($this->integer('artwork_version_id'));
                if ($version === null || Gate::denies('view', $version)) {
                    $validator->errors()->add('artwork_version_id', 'You do not have permission to reference that artwork version.');
                }
            }
        }];
    }
}
