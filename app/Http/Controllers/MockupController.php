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
        $configuration = null;
        if ($area) {
            $configuration = $version->mockupConfigurations()
                ->where('printable_area_id', $area->id)
                ->first();
        }

        $placementReviewed = $version->checks()->exists();

        return view('mockup.show', [
            'version' => $version,
            'variant' => $variant,
            'area' => $area,
            'fitted' => $fitted,
            'hasImage' => $pixels !== null,
            'modelUrl' => $fitted && $template->supportsPreview()
                ? asset($template->model_path) : null,
            'canEdit' => $fitted && ! $placementReviewed && Gate::allows('configureMockup', $version),
            'placementReviewed' => $placementReviewed,
            'placement' => [
                'x' => $configuration?->x ?? round(($area?->width ?? 0) / 2, 6),
                'y' => $configuration?->y ?? round(($area?->height ?? 0) / 2, 6),
                'scale' => $configuration?->scale ?? 0.75,
                'rotation' => $configuration?->rotation ?? 0,
            ],
        ]);
    }

    public function update(SaveMockupRequest $request, ArtworkVersion $version): RedirectResponse
    {
        $data = $request->validated();
        $area = $version->mockupVariant()?->productTemplate?->printableArea;
        if ($area === null || $area->id !== (int) $data['printable_area_id']) {
            throw ValidationException::withMessages(['printable_area_id' => 'Select the printable area for this artwork version.']);
        }

        $pixels = $version->mockupImageSize();
        if ($pixels === null) {
            throw ValidationException::withMessages(['artwork' => 'Use a readable PNG or JPEG to position artwork.']);
        }

        if (! (new MockupConfiguration($data))->fitsArtwork($area, $pixels)) {
            throw ValidationException::withMessages(['placement' => 'Keep the entire artwork inside the printable area.']);
        }

        DB::transaction(function () use ($version, $data): void {
            $locked = ArtworkVersion::lockForUpdate()->findOrFail($version->id);
            if ($locked->checks()->exists()) {
                throw ValidationException::withMessages(['placement' => 'Upload a new artwork version to change a reviewed placement.']);
            }

            MockupConfiguration::upsert(
                [[...$data, 'artwork_version_id' => $locked->id]],
                ['artwork_version_id', 'printable_area_id'],
                ['x', 'y', 'scale', 'rotation'],
            );
        }, 3);

        return to_route('mockups.show', $version)->with('success', 'Artwork placement saved.');
    }
}
