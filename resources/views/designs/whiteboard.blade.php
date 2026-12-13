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
        <button type="button" class="button" id="wb-save">Save design</button>
    </div>
</header>

<div id="wb-app"
    class="wb-layout"
    data-save-url="{{ route('designs.update', $design) }}"
    data-width="{{ $design->width }}"
    data-height="{{ $design->height }}"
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
        <p class="muted">Click an element to select, drag to reposition, or use arrow keys to nudge by 2 mm. Dimensions reflect the product printable area.</p>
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
    </aside>
</div>
@endsection
