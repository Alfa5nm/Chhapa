@extends('layout')
@section('title', $design->title)
@section('content')
<a class="back" href="{{ route('designs.index') }}">← My designs</a>

<header class="page-heading">
    <div>
        <p class="eyebrow">
            Design Whiteboard · {{ number_format($design->width, 0) }} × {{ number_format($design->height, 0) }} mm
            @if ($design->variant)
                · {{ $design->variant->product->business->name }} / {{ $design->variant->product->name }} ({{ $design->variant->size }})
            @endif
        </p>
        <h1 id="wb-heading-title">{{ $design->title }}</h1>
        @if ($design->template)
            <p class="muted">Seeded from template: {{ $design->template->name }} (all elements remain editable)</p>
        @endif
    </div>
    <div class="wb-actions">
        <span class="muted" id="wb-status" role="status" aria-live="polite">Ready</span>
        <a class="button button-secondary" href="{{ route('designs.artwork.index', $design) }}">Artwork history ({{ $versions->count() }})</a>
        <a class="button button-secondary" id="wb-open-mockup"
            @if ($latestMockupVersion) href="{{ route('mockups.show', $latestMockupVersion) }}" @else hidden @endif>Preview saved artwork</a>
        <button type="button" class="button button-secondary" id="wb-save-version">Save artwork version</button>
        <button type="button" class="button" id="wb-save">Save design</button>
    </div>
</header>

@php
    $assetPayload = $assets->map(fn ($asset) => [
        'id' => $asset->id,
        'original_name' => $asset->original_name,
        'is_raster' => $asset->isRaster(),
        'preview_url' => route('assets.download', ['asset' => $asset, 'inline' => 1]),
    ])->values();
@endphp

<div id="wb-app"
    class="wb-layout"
    data-save-url="{{ route('designs.update', $design) }}"
    data-asset-upload-url="{{ route('designs.assets.store', $design) }}"
    data-version-save-url="{{ route('designs.versions.store', $design) }}"
    data-width="{{ $design->width }}"
    data-height="{{ $design->height }}"
    data-assets="{{ json_encode($assetPayload, JSON_THROW_ON_ERROR) }}"
    data-elements="{{ json_encode($design->elements->values(), JSON_THROW_ON_ERROR) }}">

    <section class="panel wb-stage-panel stack">
        <div class="wb-toolbar">
            <button type="button" class="button button-secondary" id="wb-add-text">+ Text</button>
            <button type="button" class="button button-secondary" id="wb-add-rect">+ Rectangle</button>
            <button type="button" class="button button-secondary" id="wb-add-circle">+ Circle</button>
            <button type="button" class="button button-secondary" id="wb-add-line">+ Line</button>
            <button type="button" class="button button-secondary" id="wb-add-image">+ Image placeholder</button>
        </div>

        <div class="wb-canvas-wrap">
            <canvas id="wb-canvas" tabindex="0" aria-label="Interactive design whiteboard canvas"></canvas>
        </div>
        <p class="muted">Click an element to select, drag to move, drag any corner or edge handle to shrink/expand, or use arrow keys to nudge by 2 mm.</p>
    </section>

    <aside class="panel wb-inspector stack" aria-label="Element inspector">
        <h2>Project & element</h2>
        <label>Project title
            <input id="wb-title" maxlength="120" value="{{ $design->title }}">
        </label>

        <div id="wb-empty-selection" class="muted">
            Select an element on the canvas or add a new text, shape, or image element.
        </div>

        <div id="wb-inspector-fields" class="stack" hidden>
            <p class="eyebrow" id="wb-selected-kind">Element</p>

            <label id="wb-content-label">Text / label
                <input id="wb-el-content" maxlength="500">
            </label>

            <div id="wb-image-frame-controls" class="wb-frame-box stack" hidden>
                <label>Image inside frame
                    <select id="wb-frame-asset-select">
                        <option value="">Empty placeholder frame</option>
                        @foreach ($assets->where('is_raster') as $asset)
                            <option value="{{ $asset->id }}">{{ $asset->original_name }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="wb-asset-upload">
                    <input type="file" id="wb-frame-file" accept=".png,.jpg,.jpeg,image/png,image/jpeg">
                    <button type="button" class="button button-secondary" id="wb-frame-upload-btn">Upload into frame</button>
                    <span class="muted" id="wb-frame-status" role="status" aria-live="polite"></span>
                </div>
            </div>

            <label id="wb-shape-label" hidden>Shape
                <select id="wb-el-shape">
                    @foreach ($shapes as $shape)
                        <option value="{{ $shape }}">{{ ucfirst($shape) }}</option>
                    @endforeach
                </select>
            </label>

            <div class="wb-color-row">
                <label>Color
                    <input type="color" id="wb-el-color-picker" value="#27241F">
                </label>
                <label>Hex
                    <input id="wb-el-color-hex" maxlength="7" value="#27241F">
                </label>
            </div>

            <div class="form-grid">
                <label>X (mm) <input type="number" step="0.5" id="wb-el-x"></label>
                <label>Y (mm) <input type="number" step="0.5" id="wb-el-y"></label>
                <label>Width (mm) <input type="number" step="0.5" min="1" id="wb-el-width"></label>
                <label>Height (mm) <input type="number" step="0.5" min="1" id="wb-el-height"></label>
                <label>Rotation (°) <input type="number" step="1" min="-360" max="360" id="wb-el-rotation"></label>
                <label id="wb-font-label">Font size <input type="number" step="1" min="6" max="200" id="wb-el-font-size"></label>
            </div>

            <div class="wb-toolbar">
                <button type="button" class="button button-secondary" id="wb-bring-forward">Forward</button>
                <button type="button" class="button button-secondary" id="wb-send-backward">Backward</button>
                <button type="button" class="text-button" id="wb-delete-el">Delete element</button>
            </div>
        </div>

        <div>
            <h3>Layers</h3>
            <ul id="wb-layers" class="wb-layers"></ul>
        </div>

        <div class="stack wb-side-section">
            <div class="wb-side-header">
                <h3>Saved palettes</h3>
                <a href="{{ route('palettes.index') }}">Manage</a>
            </div>
            @if ($palettes->isEmpty())
                <p class="muted">No saved palettes yet. <a href="{{ route('palettes.index') }}">Create or extract one</a>.</p>
            @else
                <div class="stack" id="wb-palettes-list">
                    @foreach ($palettes as $palette)
                        <div class="wb-palette-card">
                            <div class="wb-side-header">
                                <strong>{{ $palette->name }}</strong>
                                <button type="button"
                                    class="text-button wb-apply-palette-btn"
                                    data-apply-url="{{ route('palettes.apply', [$palette, $design]) }}"
                                    data-palette-id="{{ $palette->id }}">Apply to all</button>
                            </div>
                            <div class="wb-swatch-strip">
                                @foreach ($palette->colors as $color)
                                    <button type="button"
                                        class="wb-swatch-btn"
                                        title="Apply {{ $color->hex_value }} to selected element"
                                        data-hex="{{ $color->hex_value }}"
                                        data-palette-id="{{ $palette->id }}"
                                        style="background: {{ $color->hex_value }};"></button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="stack wb-side-section">
            <div class="wb-side-header">
                <h3>Artwork assets</h3>
                <a href="{{ route('designs.artwork.index', $design) }}">History</a>
            </div>
            <div class="wb-asset-upload">
                <input type="file" id="wb-asset-file" accept=".png,.jpg,.jpeg,.svg,.pdf,image/png,image/jpeg,image/svg+xml,application/pdf">
                <button type="button" class="button button-secondary" id="wb-upload-asset-btn">Upload & place</button>
                <span class="muted" id="wb-asset-status" role="status" aria-live="polite"></span>
            </div>
            <ul id="wb-asset-list" class="wb-layers">
                @foreach ($assets->where('is_raster') as $asset)
                    <li>
                        <button type="button"
                            class="wb-layer-btn wb-place-asset-btn"
                            data-asset-id="{{ $asset->id }}"
                            data-asset-name="{{ $asset->original_name }}">
                            + Place: {{ $asset->original_name }}
                        </button>
                    </li>
                @endforeach
            </ul>
        </div>
    </aside>
</div>
@endsection
