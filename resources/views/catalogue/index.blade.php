@extends('layout')
@section('content')
    @if (!$category && !$provider && $search === '' && $products->onFirstPage())
        <header class="shop-hero">
            <div>
                <p class="eyebrow">Custom printing</p>
                <h1>Your designs,<br>in <em>print.</em></h1>
                <p>Choose a product, compare local print shops and see how your artwork fits.</p>
                <a class="button" href="#catalogue">Explore products ↓</a>
            </div>
            <img src="{{ asset('images/print-studio.webp') }}" alt="Printed mug, art poster and folded T-shirt"
                fetchpriority="high">
        </header>
        <h2 id="catalogue">Print catalogue</h2>
    @else
        <h1 id="catalogue">Print catalogue</h1>
    @endif
    <form class="filters" method="get" action="{{ route('catalogue.index') }}">
        <label>Find a product
            <input type="search" name="search" placeholder="Mug, poster, T-shirt" value="{{ $search }}">
        </label>
        <label>Product type
            <select name="category">
                <option value="">All product types</option>
                @foreach ($categories as $option)
                    <option @selected($category === $option)>{{ $option }}</option>
                @endforeach
            </select>
        </label>
        <label>Print business
            <select name="provider">
                <option value="">All print businesses</option>
                @foreach ($businesses as $business)
                    <option value="{{ $business->slug }}" @selected($provider === $business->slug)>{{ $business->name }}
                    </option>
                @endforeach
            </select>
        </label>
        <button class="button">Apply filters</button>
        @if ($category || $provider || $search !== '')
            <a href="{{ route('catalogue.index') }}">Clear filters</a>
        @endif
    </form>
    <div class="cards catalogue-grid">
        @forelse ($products as $product)
            @php($detailsUrl = route('catalogue.show', $product->id))
            <article class="product-card">
                <a class="category-band" href="{{ $detailsUrl }}">
                    <img src="{{ asset('images/' . strtolower($product->category) . '.svg') }}" alt="">
                    <span>{{ $product->category }}</span>
                </a>
                <div class="card-body">
                    <p class="muted">{{ $product->business->name }}</p>
                    <h2><a href="{{ $detailsUrl }}">{{ $product->name }}</a></h2>
                    <p>{{ Illuminate\Support\Str::limit($product->description, 135) }}</p>
                    <p><strong>{{ $product->variants_min_unit_price ? 'From BDT '.number_format($product->variants_min_unit_price, 2) : 'Request a quote' }}</strong>
                        · {{ $product->variants_count }} {{ Str::plural('option', $product->variants_count) }}</p>
                    <a class="card-link" href="{{ $detailsUrl }}">View options →</a>
                </div>
            </article>
        @empty
            <p class="panel">No published offerings match these filters.</p>
        @endforelse
    </div>
    @include('pagination', ['items' => $products])
@endsection
