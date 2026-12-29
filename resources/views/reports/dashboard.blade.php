@extends('layout')
@section('title', 'Business Reports Dashboard')
@section('content')
@php
    $business = $dashboard['business'];
    $filters = $dashboard['filters'];
    $sales = $dashboard['sales'];
    $delayedJobs = $dashboard['delayedJobs'];
    $qc = $dashboard['qcSummary'];
    $progress = $dashboard['progressSummary'];
    $materialUsage = $dashboard['materialUsage'];
    $orderStatusCounts = $dashboard['orderStatusCounts'];
@endphp

<header class="page-heading">
    <div>
        <p class="eyebrow">Operational Reports &amp; Exceptions (F20) · {{ $business->name }}</p>
        <h1>Business Reports Dashboard</h1>
        <p class="muted">Live business-scoped totals queried directly from orders, invoices, payments, production jobs, quality checks, and inventory movements.</p>
    </div>
</header>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the report filters</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

<section class="panel stack" style="margin-bottom: 1.5rem;">
    <form class="filters" method="get" action="{{ route('reports.index') }}" style="margin: 0;">
        <label>From date
            <input type="date" name="from" value="{{ $filters['from'] }}">
        </label>
        <label>To date
            <input type="date" name="to" value="{{ $filters['to'] }}">
        </label>
        <label>Order status
            <select name="status">
                <option value="">All statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                @endforeach
            </select>
        </label>
        <button class="button">Apply filters</button>
        <a class="button button-secondary" href="{{ route('reports.index') }}">Reset</a>
    </form>
</section>

<div class="cards" style="margin-bottom: 1.5rem;">
    <article class="panel">
        <p class="eyebrow">Sales invoiced</p>
        <h2>{{ number_format($sales['invoiced_total'], 2) }}</h2>
        <p class="muted">{{ $sales['invoices_count'] }} invoice(s)</p>
    </article>
    <article class="panel">
        <p class="eyebrow">Payments collected</p>
        <h2>{{ number_format($sales['collected_total'], 2) }}</h2>
        <p class="muted">Posted payments</p>
    </article>
    <article class="panel">
        <p class="eyebrow">Outstanding balances</p>
        <h2>{{ number_format($sales['outstanding_total'], 2) }}</h2>
        <p class="muted">{{ $sales['unpaid_invoices_count'] }} unpaid invoice(s)</p>
    </article>
    <article class="panel">
        <p class="eyebrow">Delayed jobs</p>
        <h2>{{ $delayedJobs->count() }}</h2>
        <p class="muted">Past due date</p>
    </article>
</div>

<div class="cards" style="margin-bottom: 1.5rem;">
    <section class="panel stack">
        <h2>Order status counts ({{ $dashboard['ordersTotal'] }})</h2>
        <div class="table-wrap">
            <table>
                <tbody>
                    @foreach ($orderStatusCounts as $status => $count)
                        <tr>
                            <td>{{ str_replace('_', ' ', ucfirst($status)) }}</td>
                            <td><strong>{{ $count }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel stack">
        <h2>Production &amp; quality summary</h2>
        <dl class="specs">
            <dt>Progress entries</dt>
            <dd>{{ $progress['records_count'] }} ({{ $progress['completed_steps'] }} completed steps)</dd>
            <dt>QC inspections</dt>
            <dd>{{ $qc['checks_count'] }}</dd>
            <dt>QC accepted qty</dt>
            <dd>{{ $qc['accepted_qty'] }}</dd>
            <dt>QC rejected qty</dt>
            <dd><strong>{{ $qc['rejected_qty'] }}</strong></dd>
            <dt>Unresolved reprints</dt>
            <dd><strong>{{ $qc['unresolved_reprints'] }}</strong></dd>
        </dl>
    </section>
</div>

<section class="panel stack" style="margin-bottom: 1.5rem;">
    <h2>Delayed production jobs ({{ $delayedJobs->count() }})</h2>
    @if ($delayedJobs->isEmpty())
        <p class="muted">No active production jobs are past their due date.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Job</th>
                        <th>Order / Customer</th>
                        <th>Machine</th>
                        <th>State</th>
                        <th>Due date</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($delayedJobs as $entry)
                        @php $job = $entry['job']; @endphp
                        <tr>
                            <td><strong>#{{ $job->id }}</strong> ({{ $job->quantity }} pcs)</td>
                            <td>Order #{{ $job->orderItem->order_id }} · {{ $job->orderItem->order->customer->name }}</td>
                            <td>{{ $job->schedule?->machine?->name ?? '—' }}</td>
                            <td><span class="status status-failed">{{ str_replace('_', ' ', ucfirst($job->state)) }}</span></td>
                            <td>{{ $entry['due_date']->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="panel stack" style="margin-bottom: 1.5rem;">
    <h2>Material usage (from InventoryMovement)</h2>
    @if ($materialUsage->isEmpty())
        <p class="muted">No material usage movements recorded for this period.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Material</th>
                        <th>Total used</th>
                        <th>Usage entries</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($materialUsage as $row)
                        <tr>
                            <td>{{ $row['material_name'] }}</td>
                            <td><strong>{{ $row['used_quantity'] }} {{ $row['unit'] }}</strong></td>
                            <td>{{ $row['movements_count'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="panel stack">
    <h2>Invoice balances</h2>
    @if ($sales['invoices']->isEmpty())
        <p class="muted">No invoices match the selected filters.</p>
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
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sales['invoices'] as $row)
                        <tr>
                            <td><a href="{{ route('payments.show', $row['invoice']) }}">{{ $row['invoice']->invoice_number }}</a></td>
                            <td>Order #{{ $row['invoice']->order_id }} · {{ $row['invoice']->order->customer->name }}</td>
                            <td>{{ number_format($row['total'], 2) }}</td>
                            <td>{{ number_format($row['paid'], 2) }}</td>
                            <td><strong>{{ number_format($row['balance'], 2) }}</strong></td>
                            <td><span class="status status-{{ $row['payment_status'] === 'paid' ? 'passed' : ($row['payment_status'] === 'partial' ? 'pending' : 'failed') }}">{{ ucfirst($row['payment_status']) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
