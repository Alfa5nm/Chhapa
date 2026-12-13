<?php

namespace App\Http\Requests;

use App\Models\DesignAsset;
use App\Models\DesignProject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class UploadDesignAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user() === null) {
            return false;
        }

        $design = $this->route('design');
        if ($design instanceof DesignProject) {
            return Gate::allows('update', $design);
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:'.DesignAsset::MAX_FILE_SIZE_KB,
                'mimes:png,jpg,jpeg,svg,pdf',
                'mimetypes:'.implode(',', DesignAsset::ALLOWED_MIME_TYPES),
            ],
            'design_project_id' => ['nullable', 'integer', 'exists:design_projects,id'],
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
                    $validator->errors()->add('design_project_id', 'You do not have permission to attach assets to that design project.');
                }
            }
        }];
    }
}
