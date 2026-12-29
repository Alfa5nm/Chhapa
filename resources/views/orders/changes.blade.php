@extends('layout')
@section('title', 'Order #' . $order->id . ' — Change requests')
@section('content')
<a class="back" href="{{ route('orders.show', $order) }}">← Order #{{ $order->id }}</a>

<header class="page-heading">
    <div>
        <p class="eyebrow">{{ $order->business->name }} · Controlled Order Changes (F16)</p>
        <h1>Order #{{ $order->id }} change requests</h1>
        <p class="muted">Change requests start as pending without altering the order automatically. Approved updates apply atomically across quantities, artwork, due dates, and linked jobs.</p>
    </div>
</header>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the change request</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

@if ($canRequestChange)
    <section class="panel stack">
        <h2>Request a controlled change</h2>
        <form class="stack" method="post" action="{{ route('orders.changes.store', $order) }}">
            @csrf
            <div class="form-grid">
                <label>Target order item (required for quantity or artwork changes)
                    <select name="order_item_id">
                        <option value="">Order-wide deadline change</option>
                        @foreach ($order->items as $item)
                            <option value="{{ $item->id }}" @selected(old('order_item_id') == $item->id)>
                                #{{ $item->id }} — {{ $item->variant->product->name }} ({{ $item->variant->size }}, current qty: {{ $item->quantity }})
                            </option>
                        @endforeach
                    </select>
                </label>
                <label>Proposed new quantity (optional)
                    <input type="number" name="quantity" min="1" value="{{ old('quantity') }}" placeholder="Leave blank to keep current">
                </label>
                <label>Proposed new due date (optional)
                    <input type="date" name="due_date" value="{{ old('due_date') }}" min="{{ now()->format('Y-m-d') }}">
                </label>
            </div>

            <div class="form-grid">
                <label>Proposed design project (optional)
                    <select name="design_project_id">
                        <option value="">Keep current design project</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}" @selected(old('design_project_id') == $project->id)>
                                {{ $project->title }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label>Proposed artwork version (optional)
                    <select name="artwork_version_id">
                        <option value="">Keep current artwork version</option>
                        @foreach ($artworkVersions as $version)
                            <option value="{{ $version->id }}" @selected(old('artwork_version_id') == $version->id)>
                                v{{ $version->version }} — {{ $version->original_name ?? 'snapshot.png' }}
                            </option>
                        @endforeach
                    </select>
                </label>
            </div>

            <label>Reason for change
                <input name="reason" maxlength="500" value="{{ old('reason') }}" required placeholder="e.g. Increase run from 24 to 48 mugs for extra event guests">
            </label>

            <div><button class="button">Submit change request</button></div>
        </form>
    </section>
@endif

<section class="stack" style="margin-top: 1.75rem;">
    <h2>Change request history</h2>
    @if ($order->changes->isEmpty())
        <p class="panel">No change requests recorded for Order #{{ $order->id }}.</p>
    @else
        <div class="stack">
            @foreach ($order->changes as $change)
                @php
                    $proposed = $change->proposed_change ?? [];
                    $impact = $change->impact_summary ?? [];
                    $badgeClass = match ($change->decision) {
                        'approved' => 'approved',
                        'rejected' => 'rejected',
                        default => 'pending',
                    };
                @endphp
                <article class="panel stack">
                    <div class="po-card-head">
                        <div>
                            <p class="eyebrow">
                                Change #{{ $change->id }}
                                @if ($change->orderItem)
                                    · {{ $change->orderItem->variant->product->name }} ({{ $change->orderItem->variant->size }})
                                @else
                                    · Order-wide
                                @endif
                            </p>
                            <div class="po-meta-line">
                                <span class="status status-{{ $badgeClass }}">{{ ucfirst($change->decision) }}</span>
                                <span class="muted">Requested by {{ $change->requester->name }} · {{ $change->created_at?->format('Y-m-d H:i') }}</span>
                            </div>
                        </div>
                        @if ($change->reviewer)
                            <div class="muted">
                                Reviewed by {{ $change->reviewer->name }} · {{ $change->reviewed_at?->format('Y-m-d H:i') }}
                            </div>
                        @endif
                    </div>

                    <dl class="specs">
                        <dt>Reason</dt><dd>{{ $proposed['reason'] ?? '—' }}</dd>
                        @if (isset($proposed['quantity']))
                            <dt>Proposed quantity</dt><dd><strong>{{ number_format((int) $proposed['quantity']) }} units</strong></dd>
                        @endif
                        @if (isset($proposed['due_date']))
                            <dt>Proposed due date</dt><dd><strong>{{ $proposed['due_date'] }}</strong></dd>
                        @endif
                        @if (isset($proposed['design_project_id']))
                            <dt>Proposed design</dt><dd>Project #{{ $proposed['design_project_id'] }}</dd>
                        @endif
                        @if (isset($proposed['artwork_version_id']))
                            <dt>Proposed artwork</dt><dd>Artwork Version #{{ $proposed['artwork_version_id'] }}</dd>
                        @endif
                        @if ($change->decision_notes)
                            <dt>Reviewer notes</dt><dd>{{ $change->decision_notes }}</dd>
                        @endif
                    </dl>

                    @if ($impact !== [])
                        <div class="order-impact-grid">
                            <div><strong>Proof impact:</strong> {{ $impact['proof'] ?? '—' }}</div>
                            <div><strong>Stock impact:</strong> {{ $impact['stock'] ?? '—' }}</div>
                            <div><strong>Schedule impact:</strong> {{ $impact['schedule'] ?? '—' }}</div>
                            <div><strong>Pricing impact:</strong> {{ $impact['pricing'] ?? '—' }}</div>
                        </div>
                    @endif

                    @if ($change->isPending() && $canDecideChange)
                        <form class="stack" method="post" action="{{ route('order-changes.decide', $change) }}">
                            @csrf
                            <label>Reviewer decision notes (optional)
                                <input name="decision_notes" maxlength="500" placeholder="e.g. Approved; material allocation updated">
                            </label>
                            <div class="wb-toolbar">
                                <button class="button" name="decision" value="approved">Approve & apply change</button>
                                <button class="button button-secondary" name="decision" value="rejected">Reject request</button>
                            </div>
                        </form>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>
@endsection
