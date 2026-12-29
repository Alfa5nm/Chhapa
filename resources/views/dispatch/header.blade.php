<link rel="stylesheet" href="{{ asset('css/dispatch.css') }}">
<script src="{{ asset('js/dispatch.js') }}" defer></script>
<a class="back" href="{{ route('dispatch.index') }}">← Handovers and invoices</a>
<header class="page-heading">
    <div>
        <p class="eyebrow">{{ $order->business->name }} · Order #{{ $order->id }} · {{ $order->customer->name }}</p>
        <h1>{{ $title }}</h1>
    </div>
    <nav class="nav-links">
        @if (!request()->routeIs('invoices.show'))
            @can('view-invoice', $order)
                <a href="{{ route('invoices.show', $order) }}">Invoice</a>
            @endcan
        @else
            @can('view-handover', $order)
                <a href="{{ route('fulfillments.show', $order) }}">Handovers</a>
            @endcan
        @endif
        @if (request()->routeIs('invoices.show') ? $invoice : $order->fulfillments->isNotEmpty())
            <button class="button button-secondary" data-print>Print / Save PDF</button>
        @endif
    </nav>
</header>
@if ($errors->any())
    <p role="alert" class="notice error">{{ $errors->first() }}</p>
@endif
