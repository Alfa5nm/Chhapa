@extends('layout')
@section('title', 'Quality inspection')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">{{ $business->name }} · Quality Inspection & Reprint (F15)</p>
        <h1>Quality inspection</h1>
        <p class="muted">Inspect completed production jobs, track accepted vs. rejected units, and link corrective reprint jobs to original jobs.</p>
    </div>
</header>

<nav class="subnav-tabs" aria-label="Production and quality workflow">
    <a class="button button-secondary active" href="{{ route('quality.index') }}">Quality inspection</a>
    @can('viewAny', App\Models\ProductionJob::class)
        <a class="button button-secondary" href="{{ route('production.index') }}">Production progress</a>
        <a class="button button-secondary" href="{{ route('scheduling.index') }}">Scheduling board</a>
    @endcan
</nav>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the inspection details</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

@if ($jobs->isEmpty())
    <p class="panel">No completed production jobs awaiting quality inspection yet.</p>
@else
    <div class="stack">
        @foreach ($jobs as $job)
            <article class="panel stack">
                <div class="wb-side-header">
                    <div>
                        <p class="eyebrow">
                            Job #{{ $job->id }}
                            @if ($job->reprintRecord)
                                · Corrective Reprint of Job #{{ $job->reprintRecord->original_job_id }}
                            @endif
                        </p>
                        <h2>Order #{{ $job->orderItem->order_id }} · {{ $job->orderItem->variant->product->name }} ({{ $job->orderItem->variant->size }})</h2>
                        <p class="muted">
                            Produced qty: {{ $job->quantity }} · Order status: {{ ucfirst(str_replace('_', ' ', $job->orderItem->order->status)) }}
                            · Accepted so far: {{ $job->acceptedQuantity() }}
                        </p>
                    </div>
                </div>

                @if ($canInspect)
                    <form class="stack" method="post" action="{{ route('quality.checks.store', $job) }}">
                        @csrf
                        <div class="form-grid">
                            <label>Accepted quantity
                                <input type="number" name="accepted_qty" min="0" max="{{ $job->quantity }}" value="{{ old('accepted_qty', $job->quantity) }}" required>
                            </label>
                            <label>Rejected quantity
                                <input type="number" name="rejected_qty" min="0" max="{{ $job->quantity }}" value="{{ old('rejected_qty', 0) }}" required>
                            </label>
                            <label>Defect / reprint reason (if rejected > 0)
                                <input name="reprint_reason" maxlength="500" value="{{ old('reprint_reason') }}" placeholder="e.g. Color banding on wrap">
                            </label>
                        </div>
                        <label>Inspection notes
                            <input name="notes" maxlength="2000" value="{{ old('notes') }}" placeholder="Optional QC notes">
                        </label>
                        <div><button class="button">Record quality check</button></div>
                    </form>
                @endif

                @if ($job->qualityChecks->isNotEmpty())
                    <div class="wb-side-section stack">
                        <h3>Inspection history</h3>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th scope="col">ID</th>
                                        <th scope="col">Accepted</th>
                                        <th scope="col">Rejected</th>
                                        <th scope="col">Resolution</th>
                                        <th scope="col">Linked reprint</th>
                                        <th scope="col">Inspector / Notes</th>
                                        <th scope="col">Manager waiver</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($job->qualityChecks as $check)
                                        <tr>
                                            <td>#{{ $check->id }}</td>
                                            <td>{{ $check->accepted_qty }}</td>
                                            <td>{{ $check->rejected_qty }}</td>
                                            <td>
                                                <span class="status status-{{ $check->isUnresolved() ? 'failed' : 'passed' }}">
                                                    {{ ucfirst(str_replace('_', ' ', $check->resolution_state)) }}
                                                </span>
                                            </td>
                                            <td>
                                                @forelse ($check->reprintJobs as $reprint)
                                                    <div>Reprint Job #{{ $reprint->production_job_id }} ({{ ucfirst(str_replace('_', ' ', $reprint->productionJob->state)) }})</div>
                                                    <div class="muted">{{ $reprint->reason }}</div>
                                                @empty
                                                    —
                                                @endforelse
                                            </td>
                                            <td>
                                                <div>{{ $check->inspector->name }} · {{ $check->inspected_at?->format('Y-m-d H:i') }}</div>
                                                @if ($check->notes)
                                                    <div class="muted">{{ $check->notes }}</div>
                                                @endif
                                                @if ($check->waiverManager)
                                                    <div class="muted">Waived by {{ $check->waiverManager->name }}: {{ $check->waiver_notes }}</div>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($canWaive && $check->isUnresolved())
                                                    <form class="wb-toolbar" method="post" action="{{ route('quality.checks.waive', $check) }}">
                                                        @csrf
                                                        <input name="waiver_notes" maxlength="500" required placeholder="Waiver reason" aria-label="Waiver reason">
                                                        <button class="button button-secondary">Waive</button>
                                                    </form>
                                                @else
                                                    <span class="muted">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </article>
        @endforeach
    </div>
@endif
@endsection
