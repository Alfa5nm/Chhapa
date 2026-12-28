@extends('layout')
@section('title', 'Handovers and invoices')
@section('content')
    <header class="page-heading">
        <h1>Handovers &amp; invoices</h1>
    </header>
    @forelse ($orders as $order)
        <article class="panel nav">
            <div>
                <p class="eyebrow">{{ $order->business->name }}</p>
                <h2>Order #{{ $order->id }} · {{ $order->customer->name }}</h2>
                <p>{{ ucfirst(str_replace('_', ' ', $order->status)) }} · {{ $order->items_count }} order lines</p>
            </div>
            <div class="nav-links">
                @can('view-handover', $order)
                    <a class="button button-secondary" href="{{ route('fulfillments.show', $order) }}">Handovers</a>
                @endcan
                @can('view-invoice', $order)
                    <a class="button" href="{{ route('invoices.show', $order) }}">Invoice</a>
                @endcan
            </div>
        </article>
    @empty
        <p class="panel">No orders yet.</p>
    @endforelse
    @include('pagination', ['items' => $orders])
@endsection
