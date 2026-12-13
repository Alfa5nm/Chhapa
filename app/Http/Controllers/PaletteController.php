<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExtractPaletteRequest;
use App\Http\Requests\SavePaletteRequest;
use App\Models\ColorPalette;
use App\Models\DesignAsset;
use App\Models\DesignElement;
use App\Models\DesignProject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaletteController
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('palettes.panel', [
            'palettes' => $user->colorPalettes()->with(['colors', 'project', 'sourceAsset'])->get(),
            'rasterAssets' => $user->designAssets()
                ->whereIn('mime_type', DesignAsset::RASTER_MIME_TYPES)
                ->get(),
            'projects' => $user->designProjects()->withCount('elements')->get(),
        ]);
    }

    public function store(SavePaletteRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $palette = DB::transaction(function () use ($user, $data): ColorPalette {
            $palette = ColorPalette::create([
                'user_id' => $user->id,
                'design_project_id' => $data['design_project_id'] ?? null,
                'name' => trim($data['name']),
            ]);
            $palette->replaceColors($data['colors']);

            return $palette;
        }, 3);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Color palette saved.',
                'palette' => $this->serializePalette($palette),
            ], 201);
        }

        return to_route('palettes.index')->with('success', 'Saved palette "'.$palette->name.'".');
    }

    public function extract(ExtractPaletteRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $project = $request->filled('design_project_id')
            ? DesignProject::findOrFail($request->integer('design_project_id'))
            : null;

        if ($request->hasFile('file')) {
            $asset = DesignAsset::storeUploadedFile($request->file('file'), $user, $project);
        } else {
            $asset = DesignAsset::findOrFail($request->integer('design_asset_id'));
            Gate::authorize('view', $asset);
        }

        $bytes = Storage::disk('local')->get($asset->file_path);
        $hexColors = is_string($bytes) ? ColorPalette::extractHexColorsFromBytes($bytes) : [];

        if ($hexColors === []) {
            throw ValidationException::withMessages([
                'file' => 'Could not extract colors from that image. Ensure it is a readable PNG or JPG.',
            ]);
        }

        $defaultName = pathinfo($asset->original_name, PATHINFO_FILENAME).' palette';
        $paletteName = $request->filled('name')
            ? trim((string) $request->input('name'))
            : mb_substr($defaultName !== ' palette' ? $defaultName : 'Extracted palette', 0, 100);

        $palette = DB::transaction(function () use ($user, $project, $asset, $paletteName, $hexColors): ColorPalette {
            $palette = ColorPalette::create([
                'user_id' => $user->id,
                'design_project_id' => $project?->id,
                'source_asset_id' => $asset->id,
                'name' => $paletteName,
            ]);
            $palette->replaceColors($hexColors);

            return $palette;
        }, 3);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Extracted '.count($hexColors).' colors into "'.$palette->name.'".',
                'palette' => $this->serializePalette($palette),
            ], 201);
        }

        return to_route('palettes.index')
            ->with('success', 'Extracted '.count($hexColors).' colors into palette "'.$palette->name.'".');
    }

    public function update(SavePaletteRequest $request, ColorPalette $palette): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $palette);
        $data = $request->validated();

        DB::transaction(function () use ($palette, $data): void {
            $palette->update([
                'name' => trim($data['name']),
                'design_project_id' => $data['design_project_id'] ?? $palette->design_project_id,
            ]);
            $palette->replaceColors($data['colors']);
        }, 3);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Palette updated.',
                'palette' => $this->serializePalette($palette->fresh('colors')),
            ]);
        }

        return to_route('palettes.index')->with('success', 'Updated palette "'.$palette->name.'".');
    }

    public function destroy(Request $request, ColorPalette $palette): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $palette);

        DB::transaction(function () use ($palette): void {
            DesignElement::where('color_palette_id', $palette->id)->update(['color_palette_id' => null]);
            $palette->delete();
        }, 3);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Palette deleted.']);
        }

        return to_route('palettes.index')->with('success', 'Deleted color palette.');
    }

    public function apply(Request $request, ColorPalette $palette, DesignProject $design): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $palette);
        Gate::authorize('update', $design);

        $validated = $request->validate([
            'element_ids' => ['nullable', 'array'],
            'element_ids.*' => ['integer', 'min:1'],
        ]);

        $elementIds = isset($validated['element_ids'])
            ? array_map('intval', $validated['element_ids'])
            : null;

        $updatedCount = $palette->applyToProject($design, $elementIds);
        $design->load('elements');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Applied "'.$palette->name.'" to '.$updatedCount.' element(s).',
                'elements' => $design->elements,
            ]);
        }

        return to_route('designs.show', $design)
            ->with('success', 'Applied palette "'.$palette->name.'" to '.$updatedCount.' design element(s).');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePalette(ColorPalette $palette): array
    {
        $palette->loadMissing('colors');

        return [
            'id' => $palette->id,
            'name' => $palette->name,
            'design_project_id' => $palette->design_project_id,
            'source_asset_id' => $palette->source_asset_id,
            'colors' => $palette->colors->map(fn ($color): array => [
                'position' => $color->position,
                'hex_value' => $color->hex_value,
            ])->values()->all(),
        ];
    }
}
