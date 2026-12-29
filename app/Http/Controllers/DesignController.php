<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateDesignRequest;
use App\Http\Requests\SaveDesignRequest;
use App\Models\DesignElement;
use App\Models\DesignProject;
use App\Models\DesignTemplate;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DesignController
{
    public function index(Request $request): View
    {
        $projects = $request->user()
            ->designProjects()
            ->with(['template', 'variant.product.business'])
            ->withCount('elements')
            ->paginate(12);

        $templates = DesignTemplate::orderBy('category')->orderBy('name')->get();
        $products = Product::published()->with(['business', 'variants'])->orderBy('name')->get();

        return view('designs.index', [
            'projects' => $projects,
            'templates' => $templates,
            'products' => $products,
        ]);
    }

    public function store(CreateDesignRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $template = isset($data['design_template_id'])
            ? DesignTemplate::findOrFail($data['design_template_id'])
            : null;
        $variant = isset($data['product_variant_id'])
            ? ProductVariant::with('product')->findOrFail($data['product_variant_id'])
            : null;

        $title = isset($data['title']) && trim($data['title']) !== ''
            ? trim($data['title'])
            : DesignProject::nextUntitledTitle($user);

        if ($template !== null) {
            $project = $template->instantiate($user, $title, $variant);
        } else {
            [$width, $height] = $variant !== null
                ? DesignProject::dimensionsForVariant($variant)
                : [210.0, 90.0];

            $project = new DesignProject([
                'title' => $title,
                'width' => $width,
                'height' => $height,
            ]);
            $project->owner()->associate($user);
            $project->variant()->associate($variant);
            $project->save();
        }

        return to_route('designs.show', $project)->with('success', 'Design project ready on the whiteboard.');
    }

    public function show(DesignProject $design): View
    {
        Gate::authorize('view', $design);

        $design->load([
            'elements',
            'template',
            'variant.product.business',
            'artworkVersions.uploader',
        ]);

        $owner = $design->owner;

        return view('designs.whiteboard', [
            'design' => $design,
            'kinds' => DesignElement::KINDS,
            'shapes' => DesignElement::SHAPES,
            'assets' => $owner->designAssets()->get(),
            'palettes' => $owner->colorPalettes()->with('colors')->get(),
            'versions' => $design->artworkVersions,
            'latestMockupVersion' => $design->artworkVersions->first(fn ($version) => Gate::allows('viewMockup', $version)),
        ]);
    }

    public function update(SaveDesignRequest $request, DesignProject $design): RedirectResponse|JsonResponse
    {
        $rawTitle = trim((string) ($request->validated('title') ?? ''));
        $title = $rawTitle !== ''
            ? $rawTitle
            : ($design->title !== '' ? $design->title : DesignProject::nextUntitledTitle($request->user()));
        $elements = $request->validated('elements');

        DB::transaction(function () use ($design, $title, $elements): void {
            $lockedDesign = DesignProject::lockForUpdate()->findOrFail($design->id);
            $lockedDesign->update(['title' => $title]);
            $this->syncElements($lockedDesign, $elements);
        }, 3);

        $design->refresh()->load('elements');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Design saved.',
                'title' => $design->title,
                'elements' => $design->elements,
            ]);
        }

        return to_route('designs.show', $design)->with('success', 'Design saved.');
    }

    private function syncElements(DesignProject $design, array $elements): void
    {
        $existing = $design->elements()->lockForUpdate()->get()->keyBy('id');
        $keptIds = [];

        foreach ($elements as $index => $item) {
            $payload = [
                'design_asset_id' => $item['design_asset_id'] ?? null,
                'color_palette_id' => $item['color_palette_id'] ?? null,
                'kind' => $item['kind'],
                'x' => (float) $item['x'],
                'y' => (float) $item['y'],
                'width' => (float) $item['width'],
                'height' => (float) $item['height'],
                'rotation' => (float) $item['rotation'],
                'color' => strtoupper((string) $item['color']),
                'font_size' => isset($item['font_size']) ? (int) $item['font_size'] : null,
                'stroke_width' => isset($item['stroke_width']) ? (float) $item['stroke_width'] : null,
                'content' => $item['content'] ?? null,
                'path_data' => isset($item['path_data']) && is_array($item['path_data']) ? array_values($item['path_data']) : null,
                'position' => $index,
            ];

            $id = isset($item['id']) ? (int) $item['id'] : null;
            if ($id !== null && $existing->has($id)) {
                $existing->get($id)->update($payload);
                $keptIds[] = $id;
            } else {
                $created = $design->elements()->create($payload);
                $keptIds[] = $created->id;
            }
        }

        $toDelete = $existing->keys()->reject(fn ($id) => in_array($id, $keptIds, true))->all();
        if ($toDelete !== []) {
            $design->elements()->whereIn('id', $toDelete)->delete();
        }
    }
}
