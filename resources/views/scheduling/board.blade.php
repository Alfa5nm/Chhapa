@extends('layout')
@section('title', 'Production Schedule Board')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">Constraint-Aware Job Scheduling (F13) · {{ $business->name }}</p>
        <h1>Production Schedule Board</h1>
        <p class="muted">Release proof-approved order items to compatible, active machines with downtime exclusion, overlap checks, due-date verification, and atomic material reservation.</p>
    </div>
</header>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Scheduling constraint violation</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

<section class="panel stack" style="margin-bottom: 1.25rem;">
    <h2>Release &amp; schedule a production job</h2>

    @if ($eligibleOrderItems->isEmpty())
        <p class="muted">No proof-approved order items are ready for scheduling yet. Pass preflight (F06) and obtain active customer proof approval (F07) first.</p>
    @else
        <form id="scheduling-form" class="stack" method="post" action="{{ route('scheduling.jobs.store') }}">
            @csrf
            <div class="form-grid">
                <label>Proof-approved order item
                    <select id="sched-order-item" name="order_item_id" required>
                        <option value="">Choose order item</option>
                        @foreach ($eligibleOrderItems as $item)
                            @php
                                $dims = $item->printableDimensionsMm();
                                $due = $item->due_date ?? $item->order->due_date;
                            @endphp
                            <option value="{{ $item->id }}"
                                data-quantity="{{ $item->quantity }}"
                                data-method="{{ $item->variant->method }}"
                                @selected(old('order_item_id') == $item->id)>
                                Order #{{ $item->order_id }} · {{ $item->variant->product->name }} ({{ $item->variant->method }}, {{ $item->quantity }} pcs{{ $dims ? ', ' . number_format($dims[0], 0) . '×' . number_format($dims[1], 0) . ' mm' : '' }}{{ $due ? ', due ' . $due->format('Y-m-d H:i') : '' }})
                            </option>
                        @endforeach
                    </select>
                </label>

                <label>Workflow template
                    <select name="workflow_template_id" required>
                        <option value="">Choose workflow</option>
                        @foreach ($workflowTemplates as $template)
                            <option value="{{ $template->id }}" @selected(old('workflow_template_id') == $template->id)>
                                {{ $template->name }} ({{ $template->printing_method }} · {{ $template->product->name }})
                            </option>
                        @endforeach
                    </select>
                </label>

                <label>Target machine
                    <select name="machine_id" required>
                        <option value="">Choose machine</option>
                        @foreach ($machines as $machine)
                            <option value="{{ $machine->id }}" @selected(old('machine_id') == $machine->id)>
                                {{ $machine->name }} [{{ ucfirst($machine->status) }}]
                                @if ($machine->capabilities->isNotEmpty())
                                    — {{ $machine->capabilities->map(fn ($c) => $c->method . ($c->max_width && $c->max_height ? ' ≤ ' . (int) $c->max_width . '×' . (int) $c->max_height . ' mm' : ''))->implode(', ') }}
                                @endif
                            </option>
                        @endforeach
                    </select>
                </label>

                <label>Quantity
                    <input id="sched-quantity" type="number" name="quantity" min="1" value="{{ old('quantity') }}" placeholder="Defaults to item qty">
                </label>

                <label>Starts at
                    <input type="datetime-local" name="starts_at" value="{{ old('starts_at') }}" required>
                </label>

                <label>Ends at
                    <input type="datetime-local" name="ends_at" value="{{ old('ends_at') }}" required>
                </label>

                <label>Assigned operator (optional)
                    <select name="assigned_user_id">
                        <option value="">Unassigned</option>
                        @foreach ($operators as $operator)
                            <option value="{{ $operator->id }}" @selected(old('assigned_user_id') == $operator->id)>
                                {{ $operator->name }} ({{ str_replace('_', ' ', $operator->role) }})
                            </option>
                        @endforeach
                    </select>
                </label>

                <label>Notes (optional)
                    <input name="notes" maxlength="1000" value="{{ old('notes') }}" placeholder="e.g. Run after morning calibration">
                </label>
            </div>

            @if ($materials->isNotEmpty())
                <fieldset class="panel stack" style="background: var(--paper);">
                    <legend><strong>Material reservations</strong></legend>
                    <p>Required stock is reserved automatically. Add other materials or enter a higher total below.</p>
                    <div id="sched-materials-rows" class="stack">
                        <div class="form-grid sched-material-row">
                            <label>Material
                                <select name="materials[0][material_id]">
                                    <option value="">None</option>
                                    @foreach ($materials as $material)
                                        <option value="{{ $material->id }}">
                                            {{ $material->name }} (Available: {{ $material->availableQuantity() }} {{ $material->unit }})
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Quantity to reserve
                                <input type="number" step="0.001" min="0.001" name="materials[0][quantity]" placeholder="e.g. 24">
                            </label>
                        </div>
                    </div>
                    <div>
                        <button type="button" class="button button-secondary" id="sched-add-material">+ Add material</button>
                    </div>
                </fieldset>
            @endif

            <label class="checkbox-inline">
                <input type="checkbox" name="allow_late" value="1" @checked(old('allow_late'))>
                <span>Allow scheduling past the order due date</span>
            </label>

            <div>
                <button class="button">Confirm &amp; schedule job</button>
            </div>
        </form>
    @endif
</section>

<section class="panel stack" style="margin-bottom: 1.25rem;">
    <h2>Production jobs ({{ $jobs->count() }})</h2>
    @if ($jobs->isEmpty())
        <p class="muted">No production jobs scheduled yet.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Job</th>
                        <th>Order item</th>
                        <th>Workflow &amp; Machine</th>
                        <th>Window</th>
                        <th>Materials</th>
                        <th>State</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($jobs as $job)
                        @php $slot = $job->schedule; @endphp
                        <tr>
                            <td><strong>#{{ $job->id }}</strong><div class="muted">{{ $job->quantity }} pcs</div></td>
                            <td>
                                Order #{{ $job->orderItem->order_id }} · {{ $job->orderItem->variant->product->name }}
                                <div class="muted">{{ $job->orderItem->variant->method }} · {{ $job->orderItem->order->customer->name }}</div>
                            </td>
                            <td>
                                {{ $job->workflowTemplate->name }}
                                <div class="muted">{{ $slot?->machine?->name ?? '—' }}{{ $slot?->assignedUser ? ' · ' . $slot->assignedUser->name : '' }}</div>
                            </td>
                            <td>
                                @if ($slot)
                                    {{ $slot->starts_at?->format('Y-m-d H:i') }}<br>
                                    <span class="muted">to {{ $slot->ends_at?->format('Y-m-d H:i') }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if ($job->materialReservations->isEmpty())
                                    <span class="muted">None</span>
                                @else
                                    <ul class="warning-list">
                                        @foreach ($job->materialReservations as $res)
                                            <li>{{ $res->material->name }}: {{ $res->quantity }} {{ $res->material->unit }} ({{ $res->status }})</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                            <td><span class="status status-{{ $job->state === 'completed' ? 'passed' : ($job->state === 'cancelled' ? 'failed' : 'pending') }}">{{ str_replace('_', ' ', ucfirst($job->state)) }}</span></td>
                            <td>
                                <div class="wb-toolbar">
                                    @if ($job->canTransitionTo(\App\Models\ProductionJob::STATE_IN_PROGRESS))
                                        <form method="post" action="{{ route('scheduling.jobs.advance', $job) }}">
                                            @csrf
                                            @method('patch')
                                            <input type="hidden" name="state" value="in_progress">
                                            <button class="button button-secondary">Start</button>
                                        </form>
                                    @endif
                                    @if ($job->canTransitionTo(\App\Models\ProductionJob::STATE_COMPLETED))
                                        <form method="post" action="{{ route('scheduling.jobs.advance', $job) }}">
                                            @csrf
                                            @method('patch')
                                            <input type="hidden" name="state" value="completed">
                                            <button class="button button-secondary">Complete</button>
                                        </form>
                                    @endif
                                    @if ($job->canTransitionTo(\App\Models\ProductionJob::STATE_CANCELLED))
                                        <form method="post" action="{{ route('scheduling.jobs.cancel', $job) }}">
                                            @csrf
                                            <button class="text-button">Cancel</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<div class="cards">
    <section class="panel stack">
        <h2>Machines &amp; downtime</h2>
        @if ($machines->isEmpty())
            <p class="muted">No machines configured for {{ $business->name }}.</p>
        @else
            @foreach ($machines as $machine)
                <div class="feedback-comment">
                    <div class="wb-side-header">
                        <strong>{{ $machine->name }}</strong>
                        <span class="status status-{{ $machine->isActive() ? 'passed' : 'failed' }}">{{ ucfirst($machine->status) }}</span>
                    </div>
                    <p class="muted">
                        Capabilities:
                        @if ($machine->capabilities->isEmpty())
                            None listed
                        @else
                            {{ $machine->capabilities->map(fn ($c) => $c->method . ($c->max_width && $c->max_height ? ' (max ' . (int) $c->max_width . '×' . (int) $c->max_height . ' mm)' : ''))->implode('; ') }}
                        @endif
                    </p>
                    @if ($machine->downtimes->isNotEmpty())
                        <ul class="warning-list">
                            @foreach ($machine->downtimes as $downtime)
                                <li>Downtime: {{ $downtime->reason }} ({{ $downtime->starts_at?->format('Y-m-d H:i') }} – {{ $downtime->ends_at?->format('Y-m-d H:i') }})</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        @endif
    </section>

    <section class="panel stack">
        <h2>Blocked order items ({{ $blockedOrderItems->count() }})</h2>
        @if ($blockedOrderItems->isEmpty())
            <p class="muted">Every order item for {{ $business->name }} is proof-approved and ready.</p>
        @else
            <ul class="warning-list">
                @foreach ($blockedOrderItems as $item)
                    <li>
                        <strong>Order #{{ $item->order_id }}</strong> · {{ $item->variant->product->name }} ({{ $item->quantity }} pcs) —
                        <span class="muted">awaiting passing preflight &amp; active proof approval</span>
                        · <a href="{{ route('order-items.proof.show', [$item->order, $item]) }}">Review proof</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
@endsection
