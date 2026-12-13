<?php

namespace App\Http\Requests;

use App\Models\ArtworkVersion;
use App\Models\DesignAsset;
use App\Models\DesignProject;
use App\Models\OrderItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UploadArtworkVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }

        $design = $this->route('design');
        if ($design instanceof DesignProject && Gate::denies('update', $design)) {
            return false;
        }

        $orderItem = $this->route('orderItem');
        if ($orderItem instanceof OrderItem && Gate::denies('uploadForOrderItem', [ArtworkVersion::class, $orderItem])) {
            return false;
        }

        return $design instanceof DesignProject || $orderItem instanceof OrderItem;
    }

    public function rules(): array
    {
        return [
            'file' => [
                'nullable',
                'required_without:snapshot_data',
                'file',
                'max:'.DesignAsset::MAX_FILE_SIZE_KB,
                'mimes:png,jpg,jpeg,svg,pdf',
                'mimetypes:'.implode(',', DesignAsset::ALLOWED_MIME_TYPES),
            ],
            'snapshot_data' => [
                'nullable',
                'required_without:file',
                'string',
                'max:14000000',
            ],
            'notes' => ['nullable', 'string', 'max:500'],
            'order_item_id' => ['nullable', 'integer', 'exists:order_items,id'],
            'design_project_id' => ['nullable', 'integer', 'exists:design_projects,id'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->filled('snapshot_data') && !$this->hasFile('file')) {
                $raw = (string) $this->input('snapshot_data');
                if (!str_starts_with($raw, 'data:image/png;base64,')) {
                    $validator->errors()->add('snapshot_data', 'Whiteboard snapshot must be a valid PNG image.');
                } else {
                    $decoded = base64_decode(substr($raw, strlen('data:image/png;base64,')), true);
                    if ($decoded === false || strlen($decoded) > DesignAsset::MAX_FILE_SIZE_BYTES || !str_starts_with($decoded, "\x89PNG\r\n\x1a\n")) {
                        $validator->errors()->add('snapshot_data', 'Snapshot PNG payload is invalid or exceeds 10 MB.');
                    }
                }
            }

            $orderItemId = $this->input('order_item_id');
            if ($orderItemId !== null && $orderItemId !== '') {
                $item = OrderItem::with('order')->find($orderItemId);
                if ($item === null || Gate::denies('uploadForOrderItem', [ArtworkVersion::class, $item])) {
                    $validator->errors()->add('order_item_id', 'You do not have permission to upload artwork for that order item.');
                }
            }

            $projectId = $this->input('design_project_id');
            if ($projectId !== null && $projectId !== '') {
                $project = DesignProject::find($projectId);
                if ($project === null || Gate::denies('update', $project)) {
                    $validator->errors()->add('design_project_id', 'You do not have permission to attach that design project.');
                }
            }
        }];
    }
}
