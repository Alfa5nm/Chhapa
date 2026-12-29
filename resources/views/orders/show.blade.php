@extends('layout')
@section('title', 'Order #' . $order->id)
@section('content')
<a class="back" href="{{ route('orders.index') }}">← All orders</a>

<header class="page-heading">
    <div>
        <p class="eyebrow">{{ $order->business->name }} · Customer Order (F02)</p>
        <h1>Order #{{ $order->id }}</h1>
        <p class="muted">
            Customer: {{ $order->customer->name }}
            · Status: <strong>{{ ucwords(str_replace('_', ' ', $order->status)) }}</strong>
            @if ($order->is_bulk)
                · <span class="status status-published">Bulk / Business Owner Order</span>
            @endif
            @if ($order->due_date)
                · Due {{ $order->due_date->format('Y-m-d') }}
            @endif
        </p>
    </div>
    @if ($canRequestChange || $canDecideChange)
        <div class="wb-toolbar">
            <a class="button button-secondary" href="{{ route('orders.changes.index', $order) }}">
                Change requests ({{ $order->changes->count() }})
            </a>
        </div>
    @endif
</header>

<section class="po-stats" aria-label="Order summary">
    <div class="po-stat-card">
        <span class="muted">Order items</span>
        <strong>{{ $order->items->count() }}</strong>
    </div>
    <div class="po-stat-card">
        <span class="muted">Total units</span>
        <strong>{{ $order->items->sum('quantity') }}</strong>
    </div>
    <div class="po-stat-card">
        <span class="muted">Indicative total</span>
        <strong>{{ $order->indicativeTotal() > 0 ? '৳' . number_format($order->indicativeTotal(), 2) : 'Quote' }}</strong>
    </div>
    <div class="po-stat-card">
        <span class="muted">Pending changes</span>
        <strong>{{ $order->changes->where('decision', App\Models\OrderChange::DECISION_PENDING)->count() }}</strong>
    </div>
</section>

@if ($order->notes)
    <section class="panel" style="margin-bottom: 1.25rem;">
        <p class="eyebrow">Order notes</p>
        <p>{{ $order->notes }}</p>
    </section>
@endif

<section class="stack">
    <h2>Order items</h2>
    @foreach ($order->items as $index => $item)
        <article class="panel stack">
            <div class="po-card-head">
                <div>
                    <p class="eyebrow">Item {{ $index + 1 }} · {{ $item->variant->product->category }}</p>
                    <h3>{{ $item->variant->product->name }} — {{ $item->variant->size }} ({{ $item->variant->material }} · {{ $item->variant->method }})</h3>
                </div>
                <div>
                    @if ($item->lineSubtotal() !== null)
                        <span class="price">৳{{ number_format($item->lineSubtotal(), 2) }}</span>
                        <div class="muted">৳{{ number_format((float) $item->unit_price_snapshot, 2) }} × {{ $item->quantity }}</div>
                    @else
                        <span class="status">Quotation required</span>
                    @endif
                </div>
            </div>

            <dl class="specs">
                <dt>Quantity</dt>
                <dd>
                    {{ number_format($item->quantity) }} units
                    @if ($order->is_bulk)
                        (Bulk order · min {{ $item->variant->min_quantity }})
                    @else
                        (allowed {{ $item->variant->min_quantity }}–{{ $item->variant->max_quantity }})
                    @endif
                </dd>
                <dt>Item due date</dt><dd>{{ $item->due_date?->format('Y-m-d') ?? $order->due_date?->format('Y-m-d') ?? 'Not specified' }}</dd>
                <dt>Specifications</dt><dd>{{ $item->specifications ?: '—' }}</dd>
                <dt>Design project</dt>
                <dd>
                    @if ($item->designProject)
                        {{ $item->designProject->title }}
                    @else
                        —
                    @endif
                </dd>
                <dt>Artwork version</dt>
                <dd>
                    @if ($item->artworkVersion)
                        v{{ $item->artworkVersion->version }} ({{ $item->artworkVersion->original_name ?? 'snapshot.png' }})
                    @else
                        Uploaded via Artwork History
                    @endif
                </dd>
                <dt>Prepress &amp; proof status</dt>
                <dd>
                    @php $prepress = $item->prepressSummary(); @endphp
                    <span class="status status-{{ $prepress['class'] }}">{{ $prepress['label'] }}</span>
                </dd>
            </dl>

            <div class="wb-toolbar">
                <a class="button button-secondary" href="{{ route('order-items.artwork.index', [$order, $item]) }}">Artwork history</a>
                @can('reviewArtwork', $order)
                    <a class="button" href="{{ route('order-items.preflight.show', [$order, $item]) }}">Preflight review</a>
                @endcan
                <a class="button button-secondary" href="{{ route('order-items.feedback.index', [$order, $item]) }}">Feedback</a>
                <a class="button button-secondary" href="{{ route('order-items.proof.show', [$order, $item]) }}">Proof approval</a>
            </div>
        </article>
    @endforeach
</section>
@endsection
