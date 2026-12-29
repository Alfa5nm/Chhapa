@extends('layout')
@section('title', 'Payments · ' . $invoice->invoice_number)
@section('content')
<a class="back" href="{{ route('payments.index') }}">← Back to payment ledger</a>

<header class="page-heading">
    <div>
        <p class="eyebrow">Invoice Payments (F19) · {{ $invoice->order->business->name }}</p>
        <h1>{{ $invoice->invoice_number }}</h1>
        <p class="muted">
            Order #{{ $invoice->order_id }} · Customer: {{ $invoice->order->customer->name }}
            · Issued {{ $invoice->issued_at?->format('Y-m-d H:i') }}
            · <span class="status status-{{ $paymentStatus === 'paid' ? 'passed' : ($paymentStatus === 'partial' ? 'pending' : 'failed') }}">{{ ucfirst($paymentStatus) }}</span>
        </p>
    </div>
    <div>
        <a class="button button-secondary" href="{{ route('invoices.show', $invoice->order) }}">Open invoice details</a>
    </div>
</header>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Payment could not be recorded</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

<div class="cards" style="margin-bottom: 1.5rem;">
    <article class="panel">
        <p class="eyebrow">Invoice total</p>
        <h2>{{ number_format($total, 2) }}</h2>
    </article>
    <article class="panel">
        <p class="eyebrow">Total paid</p>
        <h2>{{ number_format($paid, 2) }}</h2>
    </article>
    <article class="panel">
        <p class="eyebrow">Outstanding balance</p>
        <h2>{{ number_format($outstanding, 2) }}</h2>
    </article>
</div>

@if ($canRecord)
    <section class="panel stack" style="margin-bottom: 1.5rem;">
        <h2>Record full or partial payment</h2>
        @if ($outstanding <= 0)
            <p class="notice" style="margin-bottom: 0;">This invoice is paid in full. No further payments can be posted.</p>
        @else
            <form class="stack" method="post" action="{{ route('payments.store', $invoice) }}">
                @csrf
                <div class="form-grid">
                    <label>Amount (max {{ number_format($outstanding, 2) }})
                        <input type="number" step="0.01" min="0.01" max="{{ number_format($outstanding, 2, '.', '') }}" name="amount" value="{{ old('amount') }}" required placeholder="e.g. {{ number_format($outstanding, 2, '.', '') }}">
                    </label>
                    <label>Method
                        <select name="method" required>
                            @foreach ($methods as $key => $label)
                                <option value="{{ $key }}" @selected(old('method') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Unique payment reference
                        <input name="reference" maxlength="120" value="{{ old('reference') }}" required placeholder="e.g. TXN-2026-0001">
                    </label>
                    <label>Paid at (optional)
                        <input type="datetime-local" name="paid_at" value="{{ old('paid_at') }}">
                    </label>
                </div>
                <label>Notes (optional)
                    <input name="notes" maxlength="1000" value="{{ old('notes') }}" placeholder="e.g. Partial advance deposit">
                </label>
                <div>
                    <button class="button">Post payment</button>
                </div>
            </form>
        @endif
    </section>
@endif

<section class="panel stack">
    <h2>Payment history ({{ $invoice->payments->count() }})</h2>
    @if ($invoice->payments->isEmpty())
        <p class="muted">No payments posted against {{ $invoice->invoice_number }} yet.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Paid at</th>
                        <th>Reference</th>
                        <th>Method</th>
                        <th>Amount</th>
                        <th>Recorded by</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice->payments as $payment)
                        <tr>
                            <td>{{ $payment->paid_at?->format('Y-m-d H:i') }}</td>
                            <td><code>{{ $payment->reference }}</code></td>
                            <td>{{ $payment->methodLabel() }}</td>
                            <td><strong>{{ number_format((float) $payment->amount, 2) }}</strong></td>
                            <td>{{ $payment->recorder?->name ?? 'Staff' }}</td>
                            <td>{{ $payment->notes ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
