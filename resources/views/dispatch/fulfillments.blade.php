@extends('layout')
@section('title', 'Handovers')
@section('content')
    @include('dispatch.header', ['title' => 'Pickup and delivery'])
    @foreach ($items as $row)
        <section class="panel stack">
            <h2>{{ $row['item']->variant->product->name }} · {{ $row['item']->variant->size }}</h2>
            <div class="form-grid">
                <span>Ordered <strong>{{ $row['item']->quantity }}</strong></span>
                <span>Remaining <strong>{{ $row['remaining'] }}</strong></span>
                <span>Ready after QC <strong>{{ $row['ready'] }}</strong></span>
            </div>
            @can('confirm-handover', $order)
                @if (!$row['ready'] && $row['remaining'])
                    <p class="muted">No more units are ready. Check the order approval and quality checks.</p>
                @endif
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
                        <input type="number" name="quantity" required min="1" max="{{ $row['ready'] }}">
                    </label>
                    <label>Evidence (optional, 5 MB)
                        <input type="file" name="proof" accept=".png,.jpg,.jpeg,.pdf">
                    </label>
                    <button class="button" @disabled(!$row['ready'])>Confirm handover</button>
                </form>
            @endcan
        </section>
    @endforeach
    <section class="panel">
        <h2>Handover history</h2>
        @forelse ($order->fulfillments as $handover)
            @foreach ($handover->lines as $line)
                <p>{{ $handover->handover_at->format('d M Y H:i') }} · {{ ucfirst($handover->method) }} ·
                    {{ $line->quantity }} × {{ $line->orderItem->variant->product->name }}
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
