@extends('layout')
@section('title', 'Product mockup')
@section('content')
    <header class="page-heading">
        <div>
            <p class="eyebrow">Artwork v{{ $version->version }}</p>
            <h1>{{ $variant?->product?->name ?? 'Artwork' }} preview</h1>
            <p class="muted">{{ $version->original_name }}. Printed colors may vary.</p>
        </div>
        <a class="button button-secondary" href="{{ route('artwork-versions.download', $version) }}">Download
            artwork</a>
    </header>

    @if ($fitted)
        <div class="mockup-grid" id="mockup" data-width="{{ $area->width }}"
            data-height="{{ $area->height }}" data-art-width="{{ $fitted[0] }}"
            data-art-height="{{ $fitted[1] }}"
            data-placement="{{ json_encode($placement, JSON_THROW_ON_ERROR) }}"
            data-model="{{ $modelUrl }}">
            <section class="panel stack" aria-labelledby="preview-heading">
                <h2 id="preview-heading">Product preview</h2>
                <div class="mockup-3d" data-viewer hidden></div>
                <p class="muted" data-preview-status role="status">Showing 2D printable area.</p>
                <figure class="mockup-figure">
                    <canvas data-print-area role="img"
                        aria-label="Artwork placement inside the printable area"></canvas>
                    <img data-artwork
                        src="{{ route('artwork-versions.download', ['version' => $version, 'inline' => 1]) }}"
                        alt="Saved artwork">
                    <figcaption>{{ $area->surface_name }} · {{ $area->width }} × {{ $area->height }} mm
                    </figcaption>
                </figure>
            </section>
            <section class="panel stack" aria-labelledby="placement-heading">
                <h2 id="placement-heading">Artwork placement</h2>
                @if ($canEdit)
                    <p class="muted">X and Y measure the artwork center from the top-left corner.</p>
                    <form method="post" action="{{ route('mockups.update', $version) }}" class="stack"
                        data-placement-form>
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="printable_area_id" value="{{ $area->id }}">
                        <div class="form-grid">
                            @foreach (['x' => 'X (mm)', 'y' => 'Y (mm)', 'scale' => 'Scale', 'rotation' => 'Rotation (°)'] as $field => $label)
                                <label>{{ $label }}
                                    <input type="number" name="{{ $field }}" step="any" value="{{ old($field, $placement[$field]) }}" required>
                                </label>
                            @endforeach
                        </div>
                        <p data-placement-status role="status"></p>
                        <div><button class="button" type="submit">Save placement</button></div>
                    </form>
                @else
                    @if ($placementReviewed)
                        <p class="muted">Preflight has reviewed this version. Upload a new version to change
                            the placement.</p>
                    @endif
                    <p class="muted">X {{ $placement['x'] }} mm · Y {{ $placement['y'] }} mm · Scale
                        {{ $placement['scale'] }} · Rotation {{ $placement['rotation'] }}°</p>
                @endif
            </section>
        </div>
        <script type="importmap">
            { "imports": { "three": @json(asset('vendor/three/build/three.module.min.js')) } }
        </script>
        <script type="module" src="{{ asset('js/mockup-viewer.js') }}"></script>
    @elseif ($hasImage)
        <section class="panel stack">
            <h2>Static artwork preview</h2>
            <p class="muted">This variant has no configured mockup area.</p>
            <img class="mockup-static"
                src="{{ route('artwork-versions.download', ['version' => $version, 'inline' => 1]) }}"
                alt="Saved artwork">
        </section>
    @else
        <p class="panel">Download this artwork to review it, or use a PNG or JPEG version for inline
            preview.</p>
    @endif
@endsection
