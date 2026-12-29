@extends('layout')
@section('title', 'Handovers')
@section('content')
    @include('dispatch.header', ['title' => 'Pickup and delivery'])
    @foreach ($items as $row)
        <section class="panel stack">
            <h2>{{ $row['item']->variant->product->name }} · {{ $row['item']->variant->size }}</h2>
            <progress aria-label="Units handed over" value="{{ $row['delivered'] }}" max="{{ $row['item']->quantity }}"></progress>
            <div class="form-grid">
                <span>Ordered <strong>{{ $row['item']->quantity }}</strong></span>
                <span>Accepted by QC <strong>{{ $row['accepted'] }}</strong></span>
                <span>Handed over <strong>{{ $row['delivered'] }}</strong></span>
                <span>Remaining <strong>{{ $row['remaining'] }}</strong></span>
                <span>Ready after QC <strong>{{ $row['ready'] }}</strong></span>
            </div>
            @can('confirm-handover', $order)
                @if (!$row['ready'] && $row['remaining'])
                    <p class="muted">No more units are ready. Check the order approval and quality checks.</p>
                @endif
                @if ($row['ready'])
                    <form method="post" action="{{ route('fulfillments.store', $order) }}"
                          enctype="multipart/form-data" class="form-grid">
                        @csrf
                        <input type="hidden" name="order_item_id" value="{{ $row['item']->id }}">
                        <label>Method
                            <select name="method">
                                <option value="pickup">Pickup</option>
                                <option value="delivery">Delivery</option>
                            </select>
                        </label>
                        <label>Quantity
                            <input type="number" name="quantity" required min="1" max="{{ $row['ready'] }}" value="{{ $row['ready'] }}">
                        </label>
                        <label>Evidence (optional, 5 MB)
                            <input type="file" name="proof" accept=".png,.jpg,.jpeg,.pdf">
                        </label>
                        <button class="button">Confirm handover</button>
                        <div data-evidence></div>
                    </form>
                @endif
            @endcan
        </section>
    @endforeach
    <section class="panel">
        <h2>Handover history</h2><h3 class="print-only">Handover receipt · Order #{{ $order->id }}</h3>
        @forelse ($order->fulfillments as $handover)
            @foreach ($handover->lines as $line)
                <p>Receipt #{{ $handover->id }} · {{ $handover->handover_at->copy()->timezone('Asia/Dhaka')->format('d M Y H:i') }} Dhaka · {{ ucfirst($handover->method) }} ·
                    {{ $line->quantity }} × {{ $line->orderItem->variant->product->name }} · {{ $line->orderItem->variant->size }}
                    @if ($line->proof_path)
                        <a href="{{ route('fulfillments.proof', [$order, $line]) }}">Download evidence</a>
                    @endif
                </p>
            @endforeach
        @empty
            <p>No handovers recorded.</p>
        @endforelse
    </section>
@endsection
