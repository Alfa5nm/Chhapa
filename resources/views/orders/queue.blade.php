@extends('layout')
@section('title', 'Change request queue')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">{{ $business->name }} · Sales & Change Control (F16)</p>
        <h1>Order change requests</h1>
        <p class="muted">Review pending customer and staff change requests before approving updates to quantities, artwork, or deadlines.</p>
    </div>
</header>

@if ($changes->isEmpty())
    <p class="panel">No change requests recorded for {{ $business->name }}.</p>
@else
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Request</th>
                    <th scope="col">Order & Customer</th>
                    <th scope="col">Scope</th>
                    <th scope="col">Reason</th>
                    <th scope="col">Decision</th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($changes as $change)
                    <tr>
                        <th scope="row">#{{ $change->id }}</th>
                        <td>
                            <a href="{{ route('orders.show', $change->order) }}">Order #{{ $change->order_id }}</a>
                            <div class="muted">{{ $change->order->customer->name }}</div>
                        </td>
                        <td>
                            {{ $change->orderItem ? $change->orderItem->variant->product->name . ' (' . $change->orderItem->variant->size . ')' : 'Order-wide' }}
                        </td>
                        <td>{{ $change->proposed_change['reason'] ?? '—' }}</td>
                        <td><span class="status status-{{ $change->decision }}">{{ ucfirst($change->decision) }}</span></td>
                        <td><a class="button button-secondary" href="{{ route('orders.changes.index', $change->order_id) }}">Review</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @include('pagination', ['items' => $changes])
@endif
@endsection
