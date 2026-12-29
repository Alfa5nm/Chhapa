<?php

namespace App\Http\Requests;

use App\Models\ColorPalette;
use App\Models\DesignAsset;
use App\Models\DesignElement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveDesignRequest extends FormRequest
{
    public function authorize(): bool
    {
        $design = $this->route('design');

        return $design !== null && Gate::allows('update', $design);
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:120'],
            'elements' => ['present', 'array', 'max:1000'],
            'elements.*' => ['required', 'array:id,kind,x,y,width,height,rotation,color,font_size,stroke_width,content,path_data,design_asset_id,color_palette_id'],
            'elements.*.id' => ['nullable', 'integer', 'min:1'],
            'elements.*.kind' => ['required', Rule::in(DesignElement::KINDS)],
            'elements.*.x' => ['required', 'numeric', 'min:-1000', 'max:5000'],
            'elements.*.y' => ['required', 'numeric', 'min:-1000', 'max:5000'],
            'elements.*.width' => ['required', 'numeric', 'min:1', 'max:5000'],
            'elements.*.height' => ['required', 'numeric', 'min:1', 'max:5000'],
            'elements.*.rotation' => ['required', 'numeric', 'min:-360', 'max:360'],
            'elements.*.color' => ['required', 'string', 'regex:/\A#[0-9A-Fa-f]{6}\z/'],
            'elements.*.font_size' => ['nullable', 'integer', 'min:6', 'max:200'],
            'elements.*.stroke_width' => ['nullable', 'numeric', 'min:0.2', 'max:100'],
            'elements.*.content' => ['nullable', 'string', 'max:500'],
            'elements.*.path_data' => ['nullable', 'array', 'max:10000'],
            'elements.*.path_data.*' => ['required', 'array', 'size:2'],
            'elements.*.path_data.*.*' => ['required', 'numeric', 'min:-1000', 'max:5000'],
            'elements.*.design_asset_id' => ['nullable', 'integer', 'min:1'],
            'elements.*.color_palette_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $design = $this->route('design');
            $ownedIds = $design->elements()->pluck('id')->all();
            $ownedAssetIds = DesignAsset::where('user_id', $this->user()->id)->pluck('id')->all();
            $ownedPaletteIds = ColorPalette::where('user_id', $this->user()->id)->pluck('id')->all();
            $seenIds = [];

            foreach ($this->input('elements', []) as $index => $element) {
                $elementId = isset($element['id']) && $element['id'] !== '' ? (int) $element['id'] : null;
                if ($elementId !== null) {
                    if (!in_array($elementId, $ownedIds, true) || isset($seenIds[$elementId])) {
                        $validator->errors()->add("elements.$index.id", 'Invalid element reference for this design project.');
                    }
                    $seenIds[$elementId] = true;
                }

                $assetId = isset($element['design_asset_id']) && $element['design_asset_id'] !== '' ? (int) $element['design_asset_id'] : null;
                if ($assetId !== null && !in_array($assetId, $ownedAssetIds, true)) {
                    $validator->errors()->add("elements.$index.design_asset_id", 'Invalid design asset reference.');
                }

                $paletteId = isset($element['color_palette_id']) && $element['color_palette_id'] !== '' ? (int) $element['color_palette_id'] : null;
                if ($paletteId !== null && !in_array($paletteId, $ownedPaletteIds, true)) {
                    $validator->errors()->add("elements.$index.color_palette_id", 'Invalid color palette reference.');
                }

                if (($element['kind'] ?? null) === DesignElement::KIND_SHAPE
                    && !in_array($element['content'] ?? 'rect', DesignElement::SHAPES, true)) {
                    $validator->errors()->add("elements.$index.content", 'Choose a supported shape type.');
                }

                if (($element['kind'] ?? null) === DesignElement::KIND_STROKE) {
                    $pathData = $element['path_data'] ?? null;
                    if (!is_array($pathData) || count($pathData) < 1) {
                        $validator->errors()->add("elements.$index.path_data", 'Freehand strokes require at least one point.');
                    }
                    if (!in_array($element['content'] ?? 'brush', ['brush', 'eraser'], true)) {
                        $validator->errors()->add("elements.$index.content", 'Unsupported stroke mode.');
                    }
                }
            }
        }];
    }
}
