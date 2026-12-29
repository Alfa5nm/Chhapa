@extends('layout')
@section('title', $design->title)
@section('content')
@php
    $assetPayload = $assets->map(fn ($asset) => [
        'id' => $asset->id,
        'original_name' => $asset->original_name,
        'is_raster' => $asset->isRaster(),
        'preview_url' => route('assets.download', ['asset' => $asset, 'inline' => 1]),
    ])->values();
    $presetColors = ['#191633', '#842E25', '#D9482B', '#E69F00', '#1B7F5C', '#2563EB', '#5930DC', '#D946EF', '#6B7280', '#FFFFFF'];
@endphp

<div id="wb-app"
    class="wb-studio"
    data-save-url="{{ route('designs.update', $design) }}"
    data-asset-upload-url="{{ route('designs.assets.store', $design) }}"
    data-version-save-url="{{ route('designs.versions.store', $design) }}"
    data-shirt="{{ $design->variant?->product?->category === 'T-shirt' ? 'yes' : 'no' }}"
    data-width="{{ $design->width }}"
    data-height="{{ $design->height }}"
    data-assets="{{ json_encode($assetPayload, JSON_THROW_ON_ERROR) }}"
    data-elements="{{ json_encode($design->elements->values(), JSON_THROW_ON_ERROR) }}">

    <div class="wb-stage" id="wb-stage">
        <canvas id="wb-canvas" tabindex="0" aria-label="Whiteboard drawing canvas"></canvas>

        <textarea id="wb-text-editor" class="wb-text-editor" hidden placeholder="Type text..." aria-label="Edit text box"></textarea>

        <header class="wb-topbar" aria-label="Whiteboard toolbar">
            <div class="wb-bar-group wb-bar-left">
                <a class="wb-icon-btn" href="{{ route('designs.index') }}" title="Back to My designs" aria-label="Back to My designs">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M10 3 5 8l5 5"/>
                    </svg>
                </a>
                <input id="wb-title" class="wb-title-input" maxlength="120" value="{{ $design->title }}" title="Design name" aria-label="Design title">
                <span class="wb-dim-pill" title="Printable canvas dimensions">{{ number_format($design->width, 0) }}×{{ number_format($design->height, 0) }} mm</span>
            </div>

            <div class="wb-bar-group wb-bar-tools" role="toolbar" aria-label="Drawing tools">
                <button type="button" class="wb-tool-btn" data-tool="select" title="Select, move/resize objects, double-click text to edit, or drag empty space to pan">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3.5 2.5 12.5 8l-4.1.9-1.9 3.6-3-10Z"/>
                    </svg>
                    <span>Select</span>
                </button>
                <button type="button" class="wb-tool-btn" data-tool="text" title="Text box (click or drag on canvas to type)">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
                        <path d="M3 4h10M8 4v9M5.5 13h5"/>
                    </svg>
                    <span>Text</span>
                </button>
                <button type="button" class="wb-tool-btn active" data-tool="brush" title="Brush (freehand draw)">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m11.8 2.2 2 2-6.8 6.8-2.6.6.6-2.6 6.8-6.8Z"/>
                    <path d="M3 13.5c1.1 0 1.8-.5 2.1-1.3"/>
                </svg>
                <span>Brush</span>
            </button>
            <button type="button" class="wb-tool-btn" data-tool="line" title="Line (click and drag)">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                    <path d="M3 13 13 3"/>
                </svg>
                <span>Line</span>
            </button>
            <button type="button" class="wb-tool-btn" data-tool="circle" title="Circle / Ellipse (click and drag)">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <circle cx="8" cy="8" r="5.5"/>
                </svg>
                <span>Circle</span>
            </button>
            <button type="button" class="wb-tool-btn" data-tool="eraser" title="Eraser (drag to erase)">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true">
                    <path d="m6.5 13 7-7-3.5-3.5-7 7L5.5 13h5.5"/>
                    <path d="m5 7.5 3.5 3.5"/>
                </svg>
                <span>Eraser</span>
            </button>
            <button type="button" class="wb-tool-btn" id="wb-clear-canvas" title="Clear canvas">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M2.5 4.5h11M6 4.5V3h4v1.5M5 4.5l.6 8.5h4.8l.6-8.5"/>
                </svg>
                <span>Clear</span>
            </button>

            <span class="wb-sep" aria-hidden="true"></span>

            <div class="wb-color-wrap">
                <button type="button" class="wb-color-trigger" id="wb-color-btn" title="Color picker &amp; saved palettes" aria-expanded="false" aria-haspopup="true">
                    <span class="wb-color-dot" id="wb-active-color-dot" style="background: #191633;"></span>
                    <span>Color</span>
                </button>
                <div class="wb-popover" id="wb-color-popover" hidden>
                    <div class="wb-popover-row">
                        <span class="wb-popover-label">Presets</span>
                        <div class="wb-swatch-grid">
                            @foreach ($presetColors as $hex)
                                <button type="button"
                                    class="wb-swatch-btn"
                                    data-preset-hex="{{ $hex }}"
                                    title="Use {{ $hex }}"
                                    style="background: {{ $hex }};"></button>
                            @endforeach
                        </div>
                    </div>
                    <div class="wb-popover-row wb-custom-color-row">
                        <label class="wb-inline-label" for="wb-color-picker">Custom</label>
                        <input type="color" id="wb-color-picker" value="#191633" title="Pick custom color">
                        <span id="wb-color-hex-label" class="wb-hex-tag">#191633</span>
                    </div>
                    @if ($palettes->isNotEmpty())
                        <div class="wb-popover-row wb-saved-palettes">
                            <div class="wb-popover-head">
                                <span class="wb-popover-label">Saved palettes</span>
                                <a href="{{ route('palettes.index') }}">Manage</a>
                            </div>
                            @foreach ($palettes as $palette)
                                <div class="wb-mini-palette">
                                    <span class="wb-mini-palette-name">{{ $palette->name }}</span>
                                    <div class="wb-swatch-grid">
                                        @foreach ($palette->colors as $color)
                                            <button type="button"
                                                class="wb-swatch-btn"
                                                title="{{ $palette->name }}: {{ $color->hex_value }}"
                                                data-preset-hex="{{ $color->hex_value }}"
                                                data-palette-id="{{ $palette->id }}"
                                                style="background: {{ $color->hex_value }};"></button>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <label class="wb-stroke-control" title="Stroke / eraser width">
                <span>Size</span>
                <input type="range" id="wb-stroke-width" min="0.5" max="20" step="0.5" value="2">
                <span id="wb-stroke-label" class="wb-stroke-val">2 mm</span>
            </label>

            <span class="wb-sep" aria-hidden="true"></span>

            <input type="file" id="wb-image-input" accept=".png,.jpg,.jpeg,image/png,image/jpeg" hidden>
            <button type="button" class="wb-tool-btn" id="wb-upload-btn" title="Upload PNG or JPG image onto canvas (or drag &amp; drop)">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="2" y="3" width="12" height="10" rx="1.5"/>
                    <circle cx="5.5" cy="6.2" r="1"/>
                    <path d="m3 11.5 3.3-3.2 2.4 2.2 2.1-2 2.2 3"/>
                </svg>
                <span>Image</span>
            </button>

            <button type="button" class="wb-tool-btn" id="wb-delete-selected" title="Delete selected item" hidden>
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true">
                    <path d="M4 4l8 8M12 4l-8 8"/>
                </svg>
                <span>Delete</span>
            </button>

            <span class="wb-sep" aria-hidden="true"></span>

            <button type="button" class="wb-icon-btn" id="wb-undo" title="Undo" aria-label="Undo" disabled>
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M5 4 2 7l3 3"/>
                    <path d="M2.5 7H10a3.5 3.5 0 0 1 0 7H8"/>
                </svg>
            </button>
            <button type="button" class="wb-icon-btn" id="wb-redo" title="Redo" aria-label="Redo" disabled>
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m11 4 3 3-3 3"/>
                    <path d="M13.5 7H6a3.5 3.5 0 0 0 0 7h2"/>
                </svg>
            </button>
        </div>

        <div class="wb-bar-group wb-bar-right">
            <span class="wb-status-pill" id="wb-status" role="status" aria-live="polite">Ready</span>
            <a class="wb-link-btn" href="{{ route('designs.artwork.index', $design) }}" title="View saved artwork versions">History ({{ $versions->count() }})</a>
            <a class="wb-link-btn" id="wb-open-mockup" title="Preview saved mockup"
                @if ($latestMockupVersion) href="{{ route('mockups.show', $latestMockupVersion) }}" @else hidden @endif>Mockup</a>
            @if ($design->variant)
                <button type="button" class="wb-btn-primary" id="wb-save-version" data-preview>Save &amp; preview</button>
            @else
                <button type="button" class="wb-btn-secondary" id="wb-save-version">Save version</button>
            @endif
            <button type="button" class="wb-btn-secondary" id="wb-save" title="Save design permanently">Save</button>
        </div>
    </header>

        <div class="wb-drop-overlay" id="wb-drop-overlay" hidden>
            Drop PNG or JPG image to add to canvas
        </div>

        <div class="wb-zoom-bar" role="group" aria-label="Canvas zoom controls">
            <button type="button" class="wb-zoom-btn" id="wb-zoom-out" title="Zoom out">−</button>
            <span class="wb-zoom-readout" id="wb-zoom-label" title="Current zoom">100%</span>
            <button type="button" class="wb-zoom-btn" id="wb-zoom-in" title="Zoom in">+</button>
            <button type="button" class="wb-zoom-reset" id="wb-zoom-reset" title="Reset zoom and center canvas">Reset View</button>
        </div>
    </div>
</div>
@endsection
