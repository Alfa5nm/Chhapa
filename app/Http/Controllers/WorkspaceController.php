<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProductRequest;
use App\Models\CatalogueOptions;
use App\Models\PrintingBusiness;
use App\Models\Product;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkspaceController
{
    public function index(Request $request): View
    {
        Gate::authorize('create', Product::class);
        $business = $request->user()->managedBusiness;

        return view('workspace.index', [
            'business' => $business,
            'products' => $business->products()->withCount('variants')->orderByDesc('id')->paginate(20),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Product::class);

        return $this->form(new Product(['status' => 'draft']));
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        return $this->save($request, $request->user()->managedBusiness);
    }

    public function show(Product $product): View
    {
        Gate::authorize('update', $product);

        return view('catalogue.show', ['product' => $product->load('business', 'variants'), 'internal' => true]);
    }

    public function edit(Product $product): View
    {
        Gate::authorize('update', $product);

        return $this->form($product);
    }

    public function update(SaveProductRequest $request, Product $product): RedirectResponse
    {
        return $this->save($request, $request->user()->managedBusiness, $product);
    }

    private function form(Product $product): View
    {
        $product->load('variants');
        $rows = old('variants', $product->variants->toArray());
        if (! is_array($rows) || $rows === []) {
            $rows = [[]];
        }

        return view('workspace.form', [
            'product' => $product,
            'rows' => array_values(array_slice($rows, 0, 25)),
            'selectedCategory' => old('category', $product->category),
            'displayValue' => fn ($value) => is_scalar($value) ? $value : '',
            'categories' => CatalogueOptions::CATEGORIES,
            'statuses' => Product::STATUSES,
        ]);
    }

    private function save(SaveProductRequest $request, PrintingBusiness $business, ?Product $product = null): RedirectResponse
    {
        $fields = $request->safe()->except('variants');
        $variants = $request->validated('variants');

        try {
            $product = DB::transaction(function () use ($business, $product, $fields, $variants) {
                if ($product === null) {
                    $product = $business->products()->create($fields);
                    $product->variants()->createMany(array_map(
                        fn (array $variant): array => collect($variant)->except('id')->all(),
                        $variants
                    ));
                } else {
                    $product = $business->products()->lockForUpdate()->findOrFail($product->id);
                    $product->update($fields);
                    $this->syncVariants($product, $variants);
                }

                return $product;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['sku' => 'This SKU is already in use by your business.']);
        }

        return to_route('workspace.show', $product)->with('success', 'Offering saved.');
    }

    /**
     * Update existing variant rows in place so downstream references keep stable IDs.
     */
    private function syncVariants(Product $product, array $variants): void
    {
        $existing = $product->variants()->lockForUpdate()->get()->keyBy('id');
        $matchedIds = [];

        foreach ($variants as $index => $variantData) {
            $id = isset($variantData['id']) ? (int) $variantData['id'] : null;
            if ($id !== null && $existing->has($id)) {
                $existing->get($id)->update(collect($variantData)->except('id')->all());
                $matchedIds[$id] = true;
                $variants[$index] = null;
            }
        }

        $remainingExisting = $existing->reject(fn ($row, $id) => isset($matchedIds[$id]))->values();
        $remainingSubmitted = array_values(array_filter($variants));

        foreach ($remainingSubmitted as $index => $variantData) {
            $payload = collect($variantData)->except('id')->all();
            if ($existingRow = $remainingExisting->get($index)) {
                $existingRow->update($payload);
                $matchedIds[$existingRow->id] = true;
            } else {
                $product->variants()->create($payload);
            }
        }

        $toDelete = $existing->keys()->reject(fn ($id) => isset($matchedIds[$id]))->all();
        if ($toDelete !== []) {
            $product->variants()->whereIn('id', $toDelete)->delete();
        }
    }
}
