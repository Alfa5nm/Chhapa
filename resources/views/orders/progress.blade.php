@if ($errors->any())
    <p role="alert" class="notice">{{ $errors->first() }}</p>
@endif
@if ($order->status !== App\Models\Order::STATUS_CANCELLED)
    <section class="panel stack order-progress">
        <ol aria-label="Order progress">
            @foreach ($progress['steps'] as $key => $label)
                <li @if ($key === $progress['stage']) aria-current="step" @endif>
                    <span>{{ $loop->iteration }}</span> {{ $label }}
                </li>
            @endforeach
        </ol>
        @if ($progress['settled'])
            <strong>All items handed over and paid in full.</strong>
        @elseif ($progress['stage'] === 'production')
            <strong>All proofs approved. See each item for its production status.</strong>
        @elseif ($progress['stage'] === 'proof')
            <strong>The customer needs to review the proof for each item below.</strong>
        @elseif ($progress['stage'] === 'review')
            <strong>Check the artwork for each item below before printing.</strong>
        @endif
        @if ($order->isApprovedForDispatch())
            <div class="wb-toolbar">
                @can('view-handover', $order)
                    <a class="button button-secondary" href="{{ route('fulfillments.show', $order) }}">Handovers</a>
                @endcan
                @can('view-invoice', $order)
                    <a class="button button-secondary" href="{{ route('invoices.show', $order) }}">Invoice</a>
                @endcan
            </div>
        @endif
    </section>
@endif
