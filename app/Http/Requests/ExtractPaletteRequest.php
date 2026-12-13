<?php

namespace App\Http\Requests;

use App\Models\DesignAsset;
use App\Models\DesignProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class ExtractPaletteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:100'],
            'design_project_id' => ['nullable', 'integer', 'exists:design_projects,id'],
            'design_asset_id' => ['nullable', 'required_without:file', 'integer', 'exists:design_assets,id'],
            'file' => [
                'nullable',
                'required_without:design_asset_id',
                'file',
                'max:'.DesignAsset::MAX_FILE_SIZE_KB,
                'mimes:png,jpg,jpeg',
                'mimetypes:'.implode(',', DesignAsset::RASTER_MIME_TYPES),
            ],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $projectId = $this->input('design_project_id');
            if ($projectId !== null && $projectId !== '') {
                $project = DesignProject::find($projectId);
                if ($project === null || Gate::denies('update', $project)) {
                    $validator->errors()->add('design_project_id', 'You do not have permission to link palettes to that design project.');
                }
            }

            $assetId = $this->input('design_asset_id');
            if ($assetId !== null && $assetId !== '') {
                $asset = DesignAsset::find($assetId);
                if ($asset === null || Gate::denies('view', $asset)) {
                    $validator->errors()->add('design_asset_id', 'You do not have permission to extract colors from that asset.');
                } elseif (!$asset->isRaster()) {
                    $validator->errors()->add('design_asset_id', 'Color extraction supports PNG and JPG assets.');
                }
            }
        }];
    }
}
