@extends('layout')
@section('title', 'Invoice')
@section('content')
    @include('dispatch.header', ['title' => $invoice?->invoice_number ?? 'Final invoice'])
    @if ($invoice)
        <p>Issued {{ $invoice->issued_at->copy()->timezone('Asia/Dhaka')->format('d M Y') }} · BDT</p>
        <p><strong class="status">{{ $status }}</strong></p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Description</th><th>Quantity</th><th>Unit price</th><th>Adjustment</th><th>Amount</th></tr>
                </thead>
                <tbody>
                    @foreach ($invoice->lines as $line)
                        <tr>
                            <th>{{ $line->description }}</th>
                            <td>{{ $line->quantity ?: '—' }}</td>
                            <td>{{ $line->unit_price }}</td>
                            <td>{{ $line->adjustment }}</td>
                            <td>{{ number_format($line->subtotal(), 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><th colspan="4">Total</th><td>{{ number_format($total, 2) }}</td></tr>
                    <tr><th colspan="4">Paid</th><td>{{ number_format($paid, 2) }}</td></tr>
                    <tr><th colspan="4">Outstanding</th><td>{{ number_format($balance, 2) }}</td></tr>
                </tfoot>
            </table>
        </div>
        @can('issue-invoice', $order)
            <form data-adjust data-total="{{ $total }}" data-balance="{{ $balance }}" class="panel stack" method="post" action="{{ route('invoices.adjust', $order) }}">
                @csrf
                <h2>Record an adjustment</h2>
                <div class="form-grid">
                    <label>Adjustment type
                        <select name="kind"><option value="discount">Discount</option><option value="charge">Extra charge</option></select>
                    </label>
                    <label>Amount in BDT
                        <input type="number" name="amount" min="0.01" step="0.01" required>
                    </label>
                    <label>Reason <input name="reason" maxlength="255" required></label>
                </div>
                <output aria-live="polite"></output>
                <button class="button">Add adjustment</button>
            </form>
        @endcan
    @else
        <section class="panel stack">
            <p>No invoice has been issued.</p>
            @can('issue-invoice', $order)
                @foreach ($order->items as $item)
                    <p>{{ $item->variant->product->name }} · {{ $item->quantity }} × {{ $item->unit_price_snapshot ?? 'Price needed' }}</p>
                @endforeach
                @if ($order->hasUnpricedItems())
                    <p>Each item needs a saved price before invoicing.</p>
                @else
                    <p>Items subtotal · BDT {{ number_format($order->indicativeTotal(), 2) }} before approved adjustments</p>
                @endif
                <form method="post" action="{{ route('invoices.store', $order) }}">
                    @csrf
                    <button class="button" @disabled(!$order->isApprovedForDispatch() || $order->hasUnpricedItems())>Issue final invoice</button>
                </form>
            @endcan
        </section>
    @endif
@endsection
