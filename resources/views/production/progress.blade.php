@extends('layout')
@section('title', 'Production progress')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">{{ $business->name }} · Production Progress & Consumption (F14)</p>
        <h1>Production progress board</h1>
        <p class="muted">Track workflow stage progress with timestamps, record material consumption once per job, and complete jobs only after all required stages finish.</p>
    </div>
</header>

<nav class="subnav-tabs" aria-label="Production workflow">
    <a class="button button-secondary active" href="{{ route('production.index') }}">Production progress</a>
    @can('viewAny', App\Models\ProductionJob::class)
        <a class="button button-secondary" href="{{ route('scheduling.index') }}">Scheduling board</a>
    @endcan
    @can('viewAny', App\Models\QualityCheck::class)
        <a class="button button-secondary" href="{{ route('quality.index') }}">Quality inspection</a>
    @endcan
</nav>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the production input</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

@if ($jobs->isEmpty())
    <p class="panel">No production jobs yet for {{ $business->name }}. Schedule an approved order item on the scheduling board first.</p>
@else
    <div class="stack">
        @foreach ($jobs as $job)
            @php
                $completedStepIds = $job->completedStepIds();
                $allRequiredDone = $job->allRequiredStepsCompleted();
                $steps = $job->workflowTemplate?->steps ?? collect();
            @endphp
            <article class="panel stack">
                <div class="wb-side-header">
                    <div>
                        <p class="eyebrow">
                            Job #{{ $job->id }}
                            @if ($job->reprintRecord)
                                · Reprint for Job #{{ $job->reprintRecord->original_job_id }} ({{ $job->reprintRecord->reason }})
                            @endif
                        </p>
                        <h2>
                            Order #{{ $job->orderItem->order_id }} · {{ $job->orderItem->variant->product->name }} ({{ $job->orderItem->variant->size }})
                        </h2>
                        <p class="muted">
                            Qty: {{ $job->quantity }} · Workflow: {{ $job->workflowTemplate?->name ?? '—' }}
                            @if ($job->schedule?->machine)
                                · Machine: {{ $job->schedule->machine->name }}
                            @endif
                        </p>
                    </div>
                    <div class="wb-toolbar">
                        <span class="status status-{{ $job->isCompleted() ? 'passed' : ($job->isCancelled() ? 'failed' : 'open') }}">
                            {{ ucfirst(str_replace('_', ' ', $job->state)) }}
                        </span>
                        @if ($job->canTransitionTo(App\Models\ProductionJob::STATE_COMPLETED))
                            <form method="post" action="{{ route('scheduling.jobs.advance', $job) }}">
                                @csrf
                                @method('patch')
                                <input type="hidden" name="state" value="{{ App\Models\ProductionJob::STATE_COMPLETED }}">
                                <button class="button" @disabled(!$allRequiredDone)>Mark job complete</button>
                            </form>
                        @endif
                    </div>
                </div>

                @if ($steps->isNotEmpty())
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">#</th>
                                    <th scope="col">Workflow step</th>
                                    <th scope="col">Required</th>
                                    <th scope="col">Progress</th>
                                    <th scope="col">Record step</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($steps as $step)
                                    @php
                                        $done = in_array($step->id, $completedStepIds, true);
                                        $canStart = !$done && !$job->isCancelled() && !$job->isCompleted() && $step->canStart($completedStepIds);
                                    @endphp
                                    <tr>
                                        <td>{{ $step->position }}</td>
                                        <td>{{ $step->name }}</td>
                                        <td>{{ $step->required ? 'Required' : 'Optional' }}</td>
                                        <td>
                                            @if ($done)
                                                <span class="status status-passed">Completed</span>
                                            @elseif ($canStart)
                                                <span class="status status-open">Ready</span>
                                            @else
                                                <span class="status">Waiting</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($canStart)
                                                <form class="wb-toolbar" method="post" action="{{ route('production.progress.store', $job) }}">
                                                    @csrf
                                                    <input type="hidden" name="workflow_step_id" value="{{ $step->id }}">
                                                    <select name="state" aria-label="Step state">
                                                        <option value="completed">Completed</option>
                                                        <option value="started">Started</option>
                                                    </select>
                                                    <input type="number" name="completed_quantity" min="0" max="{{ $job->quantity }}" value="{{ $job->quantity }}" style="width: 6rem;" aria-label="Completed quantity">
                                                    <input name="notes" maxlength="500" placeholder="Step notes (optional)" style="width: 12rem;" aria-label="Step notes">
                                                    <button class="button button-secondary">Save</button>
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
                @endif

                <div class="wb-side-section stack">
                    <h3>Material consumption</h3>
                    @if ($job->hasRecordedConsumption())
                        <p class="notice" role="status">
                            Material consumption recorded once at {{ $job->material_consumed_at->format('Y-m-d H:i') }}
                            by {{ $job->consumedBy?->name ?? 'Staff' }}.
                        </p>
                        @if ($job->consumptionMovements->isNotEmpty())
                            <ul>
                                @foreach ($job->consumptionMovements as $movement)
                                    <li>{{ $movement->material->name }}: {{ $movement->quantity }} {{ $movement->material->unit }} ({{ $movement->reason }})</li>
                                @endforeach
                            </ul>
                        @endif
                    @elseif (!$job->isCancelled())
                        @php $activeReservations = $job->materialReservations->where('status', App\Models\MaterialReservation::STATUS_ACTIVE); @endphp
                        <form class="stack" method="post" action="{{ route('production.consume.store', $job) }}">
                            @csrf
                            @if ($activeReservations->isNotEmpty())
                                <p class="muted">
                                    Active reservations to consume:
                                    @foreach ($activeReservations as $res)
                                        {{ $res->material->name }} ({{ $res->quantity }} {{ $res->material->unit }})@if (!$loop->last), @endif
                                    @endforeach
                                </p>
                            @endif
                            <div class="form-grid">
                                <label>Additional material used (optional)
                                    <select name="materials[0][material_id]">
                                        <option value="">None (reservations only)</option>
                                        @foreach ($materials as $material)
                                            <option value="{{ $material->id }}">{{ $material->name }} ({{ $material->unit }})</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label>Additional quantity
                                    <input type="number" step="0.001" min="0.001" name="materials[0][quantity]" placeholder="Optional">
                                </label>
                                <label>Consumption notes
                                    <input name="notes" maxlength="500" placeholder="Optional run notes">
                                </label>
                            </div>
                            <div><button class="button button-secondary">Record material consumption</button></div>
                        </form>
                    @endif
                </div>

                @if ($job->progressRecords->isNotEmpty())
                    <div class="wb-side-section stack">
                        <h3>Timestamped progress log</h3>
                        <ul>
                            @foreach ($job->progressRecords as $record)
                                <li>
                                    <strong>{{ $record->recorded_at?->format('Y-m-d H:i') }}</strong> —
                                    {{ $record->workflowStep->name }} ({{ ucfirst($record->state) }}, {{ $record->completed_quantity }} units)
                                    by {{ $record->recorder->name }}
                                    @if ($record->notes) · {{ $record->notes }} @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </article>
        @endforeach
    </div>
@endif
@endsection
