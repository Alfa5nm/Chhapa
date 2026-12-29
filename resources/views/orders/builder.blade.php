@extends('layout')
@section('title', 'Custom Order Builder')
@section('content')
<a class="back" href="{{ route('orders.index') }}">← All orders</a>

<header class="page-heading">
    <div>
        <p class="eyebrow">Multi-Item Custom Order Request (F02)</p>
        <h1>Custom order builder</h1>
        <p class="muted">Select one printing business and configure regular or bulk print items—each with product variant, quantity pricing, specifications, due date, and artwork.</p>
    </div>
</header>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the order details</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

@php
    $businessCatalog = $businesses->mapWithKeys(function ($business) {
        $variants = [];
        foreach ($business->products as $product) {
            foreach ($product->variants as $variant) {
                $variants[] = [
                    'id' => $variant->id,
                    'label' => sprintf('%s — %s (%s / %s)', $product->name, $variant->size, $variant->material, $variant->method),
                    'min_quantity' => $variant->min_quantity,
                    'max_quantity' => $variant->max_quantity,
                    'unit_price' => $variant->unit_price !== null ? (float) $variant->unit_price : null,
                    'printable_area' => $variant->printable_area,
                ];
            }
        }
        return [$business->id => ['name' => $business->name, 'variants' => $variants]];
    });

    $specOptionGroups = [
        'Placement' => ['Full wrap / full bleed', 'Front center print', 'Double-sided print', 'Borderless edge-to-edge'],
        'Finish' => ['Glossy UV coat', 'Matte lamination', 'Scratch-resistant seal'],
        'Color' => ['Standard CMYK print', 'Exact brand color match', 'High-contrast monochrome'],
        'Packaging' => ['Individual gift box', 'Rolled in protective tube', 'Flat stack & shrink-wrap', 'Bulk carton packed'],
    ];
@endphp

<form class="stack"
    method="post"
    action="{{ route('orders.store') }}"
    id="order-builder-form"
    data-catalog="{{ json_encode($businessCatalog, JSON_THROW_ON_ERROR) }}">
    @csrf

    <section class="panel stack">
        <h2>1. Select printing business & order schedule</h2>
        <div class="form-grid">
            <label>Printing business
                <select name="printing_business_id" id="order-business-select" required>
                    <option value="">Choose a printing business</option>
                    @foreach ($businesses as $business)
                        <option value="{{ $business->id }}" @selected(old('printing_business_id') == $business->id)>
                            {{ $business->name }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label>Overall order due date (optional)
                <input type="date" name="due_date" value="{{ old('due_date') }}" min="{{ now()->format('Y-m-d') }}">
            </label>
        </div>

        <div class="order-bulk-box">
            <label class="checkbox-inline order-bulk-check">
                <input type="checkbox" name="is_bulk_order" id="order-bulk-toggle" value="1" @checked(old('is_bulk_order'))>
                <span>
                    <strong>Bulk / Business Owner Order</strong>
                    <span class="muted">— Enable wholesale & business-scale quantities (unlocks large runs above standard caps alongside regular quantities).</span>
                </span>
            </label>
        </div>

        <label>General order notes (optional)
            <textarea name="notes" rows="2" maxlength="1000" placeholder="Packaging instructions, delivery notes, or special requests">{{ old('notes') }}</textarea>
        </label>
    </section>

    <section class="panel stack">
        <div class="wb-side-header">
            <div>
                <h2>2. Print items</h2>
                <p class="muted">Mix multiple products (such as mugs, posters, and T-shirts) from the selected printing business.</p>
            </div>
            <button type="button" class="button button-secondary" id="order-add-item">+ Add item</button>
        </div>

        <div id="order-items-wrap" class="stack">
            <fieldset class="order-item-card stack" data-index="0">
                <legend>Item 1</legend>

                <label>Product option
                    <select name="items[0][product_variant_id]" class="order-variant-select" required>
                        <option value="">Select a printing business first</option>
                    </select>
                </label>

                <div class="order-qty-price-grid">
                    <label>Quantity <span class="muted order-qty-range"></span>
                        <input type="number" name="items[0][quantity]" class="order-qty-input" min="1" value="{{ old('items.0.quantity', 12) }}" required>
                    </label>
                    <div class="order-qty-price-box" aria-live="polite">
                        <span class="muted">Price for quantity</span>
                        <strong class="order-qty-price">—</strong>
                        <span class="muted order-qty-unit-note">Select a product option</span>
                    </div>
                </div>
                <p class="error order-qty-warning" role="status" hidden></p>

                <div class="order-qty-actions">
                    <span class="muted">Quick qty:</span>
                    <button type="button" class="order-qty-chip order-qty-preset" data-set-qty="min">Min</button>
                    <button type="button" class="order-qty-chip order-qty-preset" data-set-qty="25">25</button>
                    <button type="button" class="order-qty-chip order-qty-preset" data-set-qty="50">50</button>
                    <button type="button" class="order-qty-chip order-qty-preset" data-set-qty="100">100</button>
                    <span class="order-bulk-boosters" hidden>
                        <span class="muted">Bulk boost:</span>
                        <button type="button" class="order-qty-chip order-qty-chip-bulk order-qty-boost" data-add-qty="100">+100</button>
                        <button type="button" class="order-qty-chip order-qty-chip-bulk order-qty-boost" data-add-qty="500">+500</button>
                        <button type="button" class="order-qty-chip order-qty-chip-bulk order-qty-boost" data-add-qty="1000">+1,000</button>
                        <button type="button" class="order-qty-chip order-qty-chip-bulk order-qty-boost" data-add-qty="5000">+5,000</button>
                    </span>
                </div>

                <div class="form-grid">
                    <label>Item due date (optional)
                        <input type="date" name="items[0][due_date]" value="{{ old('items.0.due_date') }}" min="{{ now()->format('Y-m-d') }}">
                    </label>
                    <label>Saved artwork version (optional)
                        <select name="items[0][artwork_version_id]">
                            <option value="">None / upload after order</option>
                            @foreach ($artworkVersions as $version)
                                <option value="{{ $version->id }}" @selected(old('items.0.artwork_version_id') == $version->id)>
                                    v{{ $version->version }} — {{ $version->original_name ?? 'snapshot.png' }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <div class="order-spec-options stack">
                    <span class="order-spec-heading">Item specifications (choose up to one option per category, or add custom instructions)</span>
                    @foreach ($specOptionGroups as $groupLabel => $options)
                        @php $groupSlug = \Illuminate\Support\Str::slug($groupLabel); @endphp
                        <div class="order-spec-group">
                            <span class="muted order-spec-group-label">{{ $groupLabel }}:</span>
                            <div class="order-spec-chips">
                                @foreach ($options as $option)
                                    <label class="order-spec-chip">
                                        <input type="radio"
                                            class="order-spec-option"
                                            name="spec_choice_0_{{ $groupSlug }}"
                                            data-spec-category="{{ $groupSlug }}"
                                            value="{{ $option }}">
                                        <span>{{ $option }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    <label>Selected &amp; custom specifications
                        <input name="items[0][specifications]" class="order-specs-input" maxlength="1000" value="{{ old('items.0.specifications') }}" placeholder="Pick options above and/or type additional notes (e.g. pack by team size)">
                    </label>
                </div>

                <div class="wb-side-header">
                    <span class="muted order-line-estimate">Indicative estimate: —</span>
                    <button type="button" class="text-button order-remove-item">Remove item</button>
                </div>
            </fieldset>
        </div>
    </section>

    <section class="panel wb-side-header">
        <div>
            <strong>Estimated order total (non-binding indicative price)</strong>
            <p class="muted" id="order-total-estimate">Select a business and product options to estimate.</p>
        </div>
        <button class="button">Submit custom order</button>
    </section>
</form>

<template id="order-item-template">
    <fieldset class="order-item-card stack">
        <legend>Item</legend>

        <label>Product option
            <select data-field="product_variant_id" class="order-variant-select" required>
                <option value="">Select a printing business first</option>
            </select>
        </label>

        <div class="order-qty-price-grid">
            <label>Quantity <span class="muted order-qty-range"></span>
                <input type="number" data-field="quantity" class="order-qty-input" min="1" value="12" required>
            </label>
            <div class="order-qty-price-box" aria-live="polite">
                <span class="muted">Price for quantity</span>
                <strong class="order-qty-price">—</strong>
                <span class="muted order-qty-unit-note">Select a product option</span>
            </div>
        </div>
        <p class="error order-qty-warning" role="status" hidden></p>

        <div class="order-qty-actions">
            <span class="muted">Quick qty:</span>
            <button type="button" class="order-qty-chip order-qty-preset" data-set-qty="min">Min</button>
            <button type="button" class="order-qty-chip order-qty-preset" data-set-qty="25">25</button>
            <button type="button" class="order-qty-chip order-qty-preset" data-set-qty="50">50</button>
            <button type="button" class="order-qty-chip order-qty-preset" data-set-qty="100">100</button>
            <span class="order-bulk-boosters" hidden>
                <span class="muted">Bulk boost:</span>
                <button type="button" class="order-qty-chip order-qty-chip-bulk order-qty-boost" data-add-qty="100">+100</button>
                <button type="button" class="order-qty-chip order-qty-chip-bulk order-qty-boost" data-add-qty="500">+500</button>
                <button type="button" class="order-qty-chip order-qty-chip-bulk order-qty-boost" data-add-qty="1000">+1,000</button>
                <button type="button" class="order-qty-chip order-qty-chip-bulk order-qty-boost" data-add-qty="5000">+5,000</button>
            </span>
        </div>

        <div class="form-grid">
            <label>Item due date (optional)
                <input type="date" data-field="due_date" min="{{ now()->format('Y-m-d') }}">
            </label>
            <label>Saved artwork version (optional)
                <select data-field="artwork_version_id">
                    <option value="">None / upload after order</option>
                    @foreach ($artworkVersions as $version)
                        <option value="{{ $version->id }}">
                            v{{ $version->version }} — {{ $version->original_name ?? 'snapshot.png' }}
                        </option>
                    @endforeach
                </select>
            </label>
        </div>

        <div class="order-spec-options stack">
            <span class="order-spec-heading">Item specifications (choose up to one option per category, or add custom instructions)</span>
            @foreach ($specOptionGroups as $groupLabel => $options)
                @php $groupSlug = \Illuminate\Support\Str::slug($groupLabel); @endphp
                <div class="order-spec-group">
                    <span class="muted order-spec-group-label">{{ $groupLabel }}:</span>
                    <div class="order-spec-chips">
                        @foreach ($options as $option)
                            <label class="order-spec-chip">
                                <input type="radio"
                                    class="order-spec-option"
                                    name="spec_choice_tpl_{{ $groupSlug }}"
                                    data-spec-category="{{ $groupSlug }}"
                                    value="{{ $option }}">
                                <span>{{ $option }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <label>Selected &amp; custom specifications
                <input data-field="specifications" class="order-specs-input" maxlength="1000" placeholder="Pick options above and/or type additional notes">
            </label>
        </div>

        <div class="wb-side-header">
            <span class="muted order-line-estimate">Indicative estimate: —</span>
            <button type="button" class="text-button order-remove-item">Remove item</button>
        </div>
    </fieldset>
</template>
@endsection
