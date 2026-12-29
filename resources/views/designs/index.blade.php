@extends('layout')
@section('title', 'My designs')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">Design Studio</p>
        <h1>My designs</h1>
        <p class="muted">Choose a product, draw your design, then select Save &amp; preview to adjust the print size.</p>
    </div>
</header>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the design details</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

<section class="panel stack">
    <h2>Start a new design</h2>
    <div class="cards">
        @foreach ($products as $product)
            @if ($product->variants->isNotEmpty())
                <form class="stack" method="post" action="{{ route('designs.store') }}">
                    @csrf
                    <label>{{ $product->name }}
                        <select name="product_variant_id" required>
                            @foreach ($product->variants as $variant)
                                <option value="{{ $variant->id }}">{{ $variant->size }} · {{ $variant->finish }} · {{ $variant->method }}</option>
                            @endforeach
                        </select>
                    </label>
                    <span class="muted">{{ $product->business->name }}</span>
                    <button class="button">Design {{ $product->category }}</button>
                </form>
            @endif
        @endforeach
    </div>
    <details @if ($errors->any()) open @endif>
    <summary>Blank canvas or starter template</summary>
    <form class="stack" method="post" action="{{ route('designs.store') }}">
        @csrf
        <div class="form-grid">
            <label>Project title
                <input name="title" maxlength="120" value="{{ old('title') }}" placeholder="e.g. Autumn Cafe Mug">
            </label>
            <label>Starter template (optional)
                <select name="design_template_id">
                    <option value="">Blank canvas</option>
                    @foreach ($templates as $template)
                        <option value="{{ $template->id }}" @selected(old('design_template_id') == $template->id)>
                            {{ $template->name }} ({{ $template->category }} · {{ (int) $template->default_width }}×{{ (int) $template->default_height }} mm)
                        </option>
                    @endforeach
                </select>
            </label>
            <label>Product option (optional)
                <select name="product_variant_id">
                    <option value="">Use template / default size</option>
                    @foreach ($products as $product)
                        @foreach ($product->variants as $variant)
                            <option value="{{ $variant->id }}" @selected(old('product_variant_id') == $variant->id)>
                                {{ $product->business->name }} — {{ $product->name }} ({{ $variant->size }} · {{ $variant->printable_area }})
                            </option>
                        @endforeach
                    @endforeach
                </select>
            </label>
        </div>
        <div><button class="button">Open whiteboard</button></div>
    </form>
    </details>
</section>

<h2 style="margin-top: 1.75rem;">Saved design projects</h2>
@if ($projects->isEmpty())
    <p class="panel">You have no saved design projects yet. Start a new design above.</p>
@else
    <div class="cards">
        @foreach ($projects as $project)
            <article class="panel stack">
                <div>
                    <p class="eyebrow">
                        {{ $project->variant ? $project->variant->product->name . ' · ' . $project->variant->size : ($project->template?->category ?? 'Custom') }}
                    </p>
                    <h3><a href="{{ route('designs.show', $project) }}">{{ $project->title }}</a></h3>
                    <p class="muted">{{ number_format($project->width, 0) }} × {{ number_format($project->height, 0) }} mm · {{ $project->elements_count }} elements</p>
                    @if ($project->template)
                        <p class="muted">Template: {{ $project->template->name }}</p>
                    @endif
                </div>
                <a class="card-link" href="{{ route('designs.show', $project) }}">Edit on whiteboard →</a>
            </article>
        @endforeach
    </div>
    @include('pagination', ['items' => $projects])
@endif
@endsection
