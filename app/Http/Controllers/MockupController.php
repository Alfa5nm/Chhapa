<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveMockupRequest;
use App\Models\ArtworkVersion;
use App\Models\MockupConfiguration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MockupController
{
    public function show(ArtworkVersion $version): View
    {
        Gate::authorize('viewMockup', $version);

        $variant = $version->mockupVariant();
        $template = $variant?->productTemplate;
        $area = $template?->printableArea;
        $pixels = $version->mockupImageSize();
        $fitted = $area && $pixels ? $area->fittedArtworkSize(...$pixels) : null;
        $configuration = $area ? $version->placementFor($area) : null;
        $placementReviewed = $version->checks()->exists();

        return view('mockup.show', [
            'version' => $version,
            'saved' => $configuration !== null,
            'canOrder' => $variant?->product?->status === 'published'
                && ! $version->order_item_id && Gate::allows('create', \App\Models\Order::class),
            'variant' => $variant,
            'shirtColor' => $variant?->product->category === 'T-shirt' ? ($configuration?->shirt_color ?? '#ffffff') : null,
            'printWidth' => $configuration?->print_width ?? $area?->width,
            'printHeight' => $configuration?->print_height ?? $area?->height,
            'area' => $area,
            'fitted' => $fitted,
            'hasImage' => $pixels !== null,
            'modelUrl' => $fitted && $template->supportsPreview()
                ? asset($template->model_path) : null,
            'canEdit' => $fitted && ! $placementReviewed && Gate::allows('configureMockup', $version),
            'placementReviewed' => $placementReviewed,
            'placement' => $area ? [
                'x' => $configuration?->x ?? round($area->width / 2, 6),
                'y' => $configuration?->y ?? round($area->height / 2, 6),
                'scale' => $configuration?->scale ?? 0.75,
                'rotation' => $configuration?->rotation ?? 0,
            ] : null,
        ]);
    }

    public function update(SaveMockupRequest $request, ArtworkVersion $version): RedirectResponse
    {
        $data = $request->validated();
        $variant = $version->mockupVariant();
        $area = $variant?->productTemplate?->printableArea;
        if (isset($data['shirt_color']) && $variant?->product->category !== 'T-shirt') {
            throw ValidationException::withMessages(['shirt_color' => 'Choose a T-shirt to set a fabric color.']);
        }
        if ($area === null || $area->id !== (int) $data['printable_area_id']) {
            throw ValidationException::withMessages(['printable_area_id' => 'Select the printable area for this artwork version.']);
        }

        $pixels = $version->mockupImageSize();
        if ($pixels === null) {
            throw ValidationException::withMessages(['artwork' => 'Use a readable PNG or JPEG to position artwork.']);
        }

        DB::transaction(function () use ($version, $data, $area, $pixels): void {
            $locked = ArtworkVersion::lockForUpdate()->findOrFail($version->id);
            if ($locked->checks()->exists()) {
                throw ValidationException::withMessages(['placement' => 'Upload a new artwork version to change a reviewed placement.']);
            }

            $placement = $locked->placementFor($area) ?? new MockupConfiguration(['artwork_version_id' => $locked->id]);
            $placement->fill($data);
            if (! $placement->fitsArtwork($area, $pixels)) {
                throw ValidationException::withMessages(['placement' => 'Keep the entire artwork inside the printable area.']);
            }
            $placement->save();
        }, 3);

        return to_route('mockups.show', $version)->with('success', 'Artwork placement saved.');
    }
}
