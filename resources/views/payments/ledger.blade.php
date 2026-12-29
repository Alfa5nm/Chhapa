@extends('layout')
@section('title', 'Payment Ledger')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">Payment &amp; Outstanding Balance Ledger (F19)</p>
        <h1>Payment Ledger</h1>
        <p class="muted">
            @if ($isStaff)
                Track issued invoices, record full or partial payments, and monitor unpaid balances for {{ auth()->user()->managedBusiness->name }}.
            @else
                View posted payments and outstanding balances for your own orders.
            @endif
        </p>
    </div>
</header>

<div class="cards" style="margin-bottom: 1.5rem;">
    <article class="panel">
        <p class="eyebrow">Total invoiced</p>
        <h2>{{ number_format($totalInvoiced, 2) }}</h2>
    </article>
    <article class="panel">
        <p class="eyebrow">Total paid</p>
        <h2>{{ number_format($totalPaid, 2) }}</h2>
    </article>
    <article class="panel">
        <p class="eyebrow">Outstanding balance</p>
        <h2>{{ number_format($totalOutstanding, 2) }}</h2>
    </article>
</div>

<section class="panel stack" style="margin-bottom: 1.5rem;">
    <h2>Invoices ({{ $invoices->count() }})</h2>
    @if ($invoices->isEmpty())
        <p class="muted">No issued invoices found.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Order / Customer</th>
                        <th>Total</th>
                        <th>Paid</th>
                        <th>Outstanding</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoices as $invoice)
                        @php
                            $total = $invoice->total();
                            $paid = round($invoice->paidAmount(), 2);
                            $balance = $invoice->outstandingBalance();
                            $payStatus = $invoice->paymentStatus();
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $invoice->invoice_number }}</strong>
                                <div class="muted">{{ $invoice->issued_at?->format('Y-m-d') }}</div>
                            </td>
                            <td>
                                Order #{{ $invoice->order_id }} · {{ $invoice->order->customer->name }}
                                <div class="muted">{{ $invoice->order->business->name }}</div>
                            </td>
                            <td>{{ number_format($total, 2) }}</td>
                            <td>{{ number_format($paid, 2) }}</td>
                            <td><strong>{{ number_format($balance, 2) }}</strong></td>
                            <td><span class="status status-{{ $payStatus === 'paid' ? 'passed' : ($payStatus === 'partial' ? 'pending' : 'failed') }}">{{ ucfirst($payStatus) }}</span></td>
                            <td>
                                <a class="button button-secondary" href="{{ route('payments.show', $invoice) }}">
                                    {{ $isStaff && $balance > 0 ? 'Record payment' : 'View ledger' }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="panel stack">
    <h2>Posted payment history ({{ $payments->count() }})</h2>
    @if ($payments->isEmpty())
        <p class="muted">No payments have been posted yet.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Paid at</th>
                        <th>Invoice</th>
                        <th>Reference</th>
                        <th>Method</th>
                        <th>Amount</th>
                        <th>Recorded by</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($payments as $payment)
                        <tr>
                            <td>{{ $payment->paid_at?->format('Y-m-d H:i') }}</td>
                            <td><a href="{{ route('payments.show', $payment->invoice_id) }}">{{ $payment->invoice->invoice_number }}</a></td>
                            <td><code>{{ $payment->reference }}</code></td>
                            <td>{{ $payment->methodLabel() }}</td>
                            <td><strong>{{ number_format((float) $payment->amount, 2) }}</strong></td>
                            <td>{{ $payment->recorder?->name ?? 'Staff' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
