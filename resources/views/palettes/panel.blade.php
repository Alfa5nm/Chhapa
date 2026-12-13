@extends('layout')
@section('title', 'Color palettes')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">Color Palette Engine (F24)</p>
        <h1>Color palettes</h1>
        <p class="muted">Create custom palettes, extract dominant colors from uploaded raster artwork, and apply saved palettes to your editable designs.</p>
    </div>
</header>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the palette details</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

<div class="cards">
    <section class="panel stack">
        <h2>Extract palette from artwork</h2>
        <p class="muted">Uses server-side image sampling (PNG or JPG) to extract up to 5 dominant hex swatches.</p>
        <form class="stack" method="post" enctype="multipart/form-data" action="{{ route('palettes.extract') }}">
            @csrf
            <label>Palette name (optional)
                <input name="name" maxlength="100" value="{{ old('name') }}" placeholder="e.g. Autumn Brand Colors">
            </label>
            @if ($rasterAssets->isNotEmpty())
                <label>From existing raster asset
                    <select name="design_asset_id">
                        <option value="">Or upload a new PNG/JPG below</option>
                        @foreach ($rasterAssets as $asset)
                            <option value="{{ $asset->id }}">{{ $asset->original_name }} ({{ $asset->extensionLabel() }})</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label>Upload PNG / JPG artwork
                <input type="file" name="file" accept=".png,.jpg,.jpeg,image/png,image/jpeg">
            </label>
            @if ($projects->isNotEmpty())
                <label>Link to design project (optional)
                    <select name="design_project_id">
                        <option value="">All designs</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->title }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <div><button class="button">Extract colors</button></div>
        </form>
    </section>

    <section class="panel stack">
        <h2>Create custom palette</h2>
        <form class="stack" method="post" action="{{ route('palettes.store') }}" id="palette-create-form">
            @csrf
            <label>Palette name
                <input name="name" maxlength="100" value="{{ old('name') }}" required placeholder="e.g. Studio Terracotta">
            </label>
            @if ($projects->isNotEmpty())
                <label>Link to design project (optional)
                    <select name="design_project_id">
                        <option value="">All designs</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->title }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <div class="stack">
                <strong>Palette swatches (1–10 hex colors)</strong>
                <div id="palette-color-rows" class="stack">
                    @foreach (old('colors', ['#842E25', '#27241F', '#EDDFCE']) as $hex)
                        <div class="palette-input-row">
                            <input type="color" class="palette-picker" value="{{ $hex }}" aria-label="Color picker">
                            <input type="text" name="colors[]" class="palette-hex" maxlength="7" value="{{ $hex }}" required pattern="#[0-9A-Fa-f]{6}">
                            <button type="button" class="text-button palette-remove-color">Remove</button>
                        </div>
                    @endforeach
                </div>
                <button type="button" class="button button-secondary" id="palette-add-color">+ Add swatch</button>
            </div>
            <div><button class="button">Save palette</button></div>
        </form>
    </section>
</div>

<section class="stack" style="margin-top: 1.75rem;">
    <h2>Saved palettes</h2>
    @if ($palettes->isEmpty())
        <p class="panel">No color palettes saved yet. Extract colors from artwork or create one above.</p>
    @else
        <div class="cards">
            @foreach ($palettes as $palette)
                <article class="panel stack">
                    <div>
                        <p class="eyebrow">
                            {{ $palette->sourceAsset ? 'Extracted from ' . $palette->sourceAsset->original_name : 'Custom palette' }}
                        </p>
                        <h3>{{ $palette->name }}</h3>
                        @if ($palette->project)
                            <p class="muted">Linked project: {{ $palette->project->title }}</p>
                        @endif
                    </div>

                    <div class="palette-swatches">
                        @foreach ($palette->colors as $color)
                            <div class="palette-swatch-chip">
                                <span class="palette-swatch-box" style="background: {{ $color->hex_value }};"></span>
                                <code>{{ $color->hex_value }}</code>
                            </div>
                        @endforeach
                    </div>

                    @if ($projects->isNotEmpty())
                        <form class="palette-apply-form" method="post" action="{{ route('palettes.apply', [$palette, $palette->project ?? $projects->first()]) }}" data-palette-id="{{ $palette->id }}">
                            @csrf
                            <label>Apply to design project
                                <select class="palette-apply-project">
                                    @foreach ($projects as $project)
                                        <option value="{{ route('palettes.apply', [$palette, $project]) }}" @selected($palette->design_project_id === $project->id)>
                                            {{ $project->title }} ({{ $project->elements_count }} elements)
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <button class="button button-secondary">Apply palette</button>
                        </form>
                    @endif

                    <div class="wb-toolbar">
                        <form method="post" action="{{ route('palettes.destroy', $palette) }}">
                            @csrf
                            @method('delete')
                            <button class="text-button">Delete palette</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>
@endsection
