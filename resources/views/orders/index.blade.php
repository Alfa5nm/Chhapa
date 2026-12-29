@extends('layout')
@section('title', 'Orders')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">Custom Orders & Change Control (F02 + F16)</p>
        <h1>Orders</h1>
        <p class="muted">Review multi-item custom orders, track specifications per item, and manage controlled order change requests.</p>
    </div>
    <div class="wb-toolbar">
        @if ($canViewChangeQueue)
            <a class="button button-secondary" href="{{ route('order-changes.index') }}">Change request queue</a>
        @endif
        @if ($canCreateOrder)
            <a class="button" href="{{ route('orders.create') }}">+ Build custom order</a>
        @endif
    </div>
</header>

@if ($orders->isEmpty())
    <section class="panel stack">
        <p>No orders found yet.</p>
        @if ($canCreateOrder)
            <div><a class="button" href="{{ route('orders.create') }}">Build your first custom order</a></div>
        @endif
    </section>
@else
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Order</th>
                    <th scope="col">Business / Customer</th>
                    <th scope="col">Items</th>
                    <th scope="col">Indicative Total</th>
                    <th scope="col">Due Date</th>
                    <th scope="col">Status</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $order)
                    @php
                        $pendingChanges = $order->changes->where('decision', App\Models\OrderChange::DECISION_PENDING)->count();
                    @endphp
                    <tr>
                        <th scope="row">#{{ $order->id }}</th>
                        <td>
                            <div><strong>{{ $order->business->name }}</strong></div>
                            <div class="muted">{{ $order->customer->name }}</div>
                        </td>
                        <td>
                            {{ $order->items->count() }} item(s)
                            <div class="muted">
                                {{ $order->items->map(fn ($item) => $item->variant->product->name . ' × ' . $item->quantity)->implode(', ') }}
                            </div>
                        </td>
                        <td>
                            @if ($order->indicativeTotal() > 0)
                                <strong>৳{{ number_format($order->indicativeTotal(), 2) }}</strong>
                                @if ($order->hasUnpricedItems())
                                    <div class="muted">+ quotation items</div>
                                @endif
                            @else
                                <span class="muted">Quotation required</span>
                            @endif
                        </td>
                        <td>{{ $order->due_date?->format('Y-m-d') ?? 'Flexible' }}</td>
                        <td>
                            <span class="status">{{ ucwords(str_replace('_', ' ', $order->status)) }}</span>
                            @if ($order->is_bulk)
                                <span class="status status-published">Bulk order</span>
                            @endif
                            @foreach ($order->items as $item)
                                @php $prepress = $item->prepressSummary(); @endphp
                                <div style="margin-top: .25rem;">
                                    <span class="status status-{{ $prepress['class'] }}">{{ $prepress['label'] }}</span>
                                </div>
                            @endforeach
                            @if ($pendingChanges > 0)
                                <span class="status status-pending">{{ $pendingChanges }} pending change(s)</span>
                            @endif
                        </td>
                        <td>
                            <div class="wb-toolbar">
                                <a class="button button-secondary" href="{{ route('orders.show', $order) }}">Details</a>
                                @if (auth()->user()->can('requestChange', $order) || auth()->user()->can('decideChange', $order))
                                    <a class="button button-secondary" href="{{ route('orders.changes.index', $order) }}">Changes</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @include('pagination', ['items' => $orders])
@endif
@endsection
