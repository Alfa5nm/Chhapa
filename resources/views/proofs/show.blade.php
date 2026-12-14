@extends('layout')
@section('title', 'Proof Approval · Order #' . $order->id)
@section('content')
<a class="back" href="{{ route('order-items.artwork.index', [$order, $orderItem]) }}">← Back to artwork history</a>

<header class="page-heading">
    <div>
        <p class="eyebrow">Version-Specific Proof Approval (F07) · {{ $order->business->name }}</p>
        <h1>Order #{{ $order->id }} · {{ $orderItem->variant->product->name }}</h1>
        <p class="muted">
            Order status: <span class="status">{{ str_replace('_', ' ', ucfirst($order->status)) }}</span>
            · Customer: {{ $order->customer->name }}
            · {{ $orderItem->quantity }} pcs ({{ $orderItem->variant->size }})
        </p>
    </div>
</header>

<nav class="subnav-tabs" aria-label="Order item review workflow">
    <a class="button button-secondary" href="{{ route('order-items.artwork.index', [$order, $orderItem]) }}">Artwork history</a>
    @can('reviewArtwork', $order)
        <a class="button button-secondary" href="{{ route('order-items.preflight.show', [$order, $orderItem]) }}">Preflight review</a>
    @endcan
    <a class="button button-secondary" href="{{ route('order-items.feedback.index', [$order, $orderItem]) }}">Design feedback</a>
    <a class="button button-secondary active" href="{{ route('order-items.proof.show', [$order, $orderItem]) }}">Proof approval</a>
</nav>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Action blocked</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

@if ($latestVersion === null)
    <section class="panel stack">
        <h2>No artwork versions uploaded yet</h2>
        <p class="muted">Upload an artwork version and pass preflight checks before a proof can be sent for customer approval.</p>
        <div>
            <a class="button" href="{{ route('order-items.artwork.index', [$order, $orderItem]) }}">Open artwork upload</a>
        </div>
    </section>
@else
    @php
        $latestCheck = $latestVersion->checks->first();
        $latestProof = $latestVersion->proofApprovals->firstWhere('order_item_id', $orderItem->id);
    @endphp

    <section class="panel stack" style="margin-bottom: 1.25rem;">
        <div class="wb-side-header">
            <div>
                <p class="eyebrow">Latest Artwork Version: v{{ $latestVersion->version }}</p>
                <h2>{{ $latestVersion->original_name ?? 'snapshot.png' }}</h2>
                <p class="muted">
                    Preflight:
                    @if ($latestCheck)
                        <span class="status status-{{ $latestCheck->result }}">{{ ucfirst($latestCheck->result) }}</span>
                    @else
                        <span class="status">Not checked</span>
                    @endif
                    · Latest proof approval:
                    @if ($hasApprovedLatest)
                        <span class="status status-approved">Approved for production</span>
                    @elseif ($latestProof)
                        <span class="status status-{{ $latestProof->decision }}">{{ ucfirst($latestProof->decision) }}</span>
                    @else
                        <span class="status">Not sent yet</span>
                    @endif
                </p>
            </div>

            <div class="wb-toolbar">
                <a class="button button-secondary" href="{{ route('artwork-versions.download', $latestVersion) }}">Download v{{ $latestVersion->version }}</a>
                @can('viewMockup', $latestVersion)
                    <a class="button button-secondary" href="{{ route('mockups.show', $latestVersion) }}">View 3D Mockup</a>
                @endcan
                @if ($latestVersion->project && auth()->user()->can('view', $latestVersion->project))
                    <a class="button button-secondary" href="{{ route('designs.show', $latestVersion->project) }}">Revise in Whiteboard</a>
                @endif
            </div>
        </div>

        @if ($latestVersion->isRasterPreviewable())
            <div>
                <img class="artwork-thumb" style="max-width: 18rem; max-height: 14rem;"
                    src="{{ route('artwork-versions.download', ['version' => $latestVersion, 'inline' => 1]) }}"
                    alt="Proof preview for v{{ $latestVersion->version }}">
            </div>
        @endif

        @if ($canReview)
            <div class="panel stack" style="background: var(--paper);">
                <h3>Prepress & production controls</h3>
                @if ($latestVersion->hasFailedPreflight())
                    <p class="error">
                        Preflight check failed for v{{ $latestVersion->version }}. Sending proofs and production release are blocked until a passing check is recorded.
                    </p>
                @elseif (!$latestVersion->hasPassedPreflight())
                    <p class="muted">
                        Run and pass preflight checks on v{{ $latestVersion->version }} before sending a proof to the customer.
                    </p>
                @endif

                <form class="stack" method="post" action="{{ route('order-items.proof.send', [$order, $orderItem, $latestVersion]) }}">
                    @csrf
                    <label>Proof notes for customer (optional)
                        <input name="proof_notes" maxlength="1000" value="{{ old('proof_notes') }}" placeholder="e.g. Verified 210x90 mm wrap margins and resolution">
                    </label>
                    <div class="wb-toolbar">
                        <button class="button" @disabled(!$latestVersion->hasPassedPreflight())>
                            Send proof for v{{ $latestVersion->version }}
                        </button>
                        <a class="button button-secondary" href="{{ route('order-items.preflight.show', [$order, $orderItem, 'version_id' => $latestVersion->id]) }}">Open preflight review</a>
                    </div>
                </form>

                <form method="post" action="{{ route('order-items.release', [$order, $orderItem]) }}">
                    @csrf
                    <button class="button button-secondary" @disabled(!$hasApprovedLatest || $order->status === \App\Models\Order::STATUS_IN_PRODUCTION)>
                        {{ $order->status === \App\Models\Order::STATUS_IN_PRODUCTION ? 'Already in production' : 'Release to production (requires v' . $latestVersion->version . ' approval)' }}
                    </button>
                </form>
            </div>
        @endif

        @if ($canApprove)
            <div class="panel stack" style="background: var(--paper);">
                <h3>Customer proof decision for v{{ $latestVersion->version }}</h3>
                @if ($latestProof === null)
                    <p class="muted">Prepress staff has not sent a proof for v{{ $latestVersion->version }} yet.</p>
                @elseif ($latestProof->isApproved())
                    <p class="notice" style="margin-bottom: 0;">
                        You approved Artwork Version v{{ $latestVersion->version }} on {{ $latestProof->approved_at?->format('Y-m-d H:i') }}.
                    </p>
                @else
                    @if ($latestProof->proof_notes)
                        <p><strong>Prepress notes:</strong> {{ $latestProof->proof_notes }}</p>
                    @endif
                    @if ($latestProof->isRejected())
                        <p class="error">
                            You requested changes on v{{ $latestVersion->version }}. Revise your design or upload a new version to restart proof approval.
                        </p>
                    @endif

                    <form class="stack" method="post"
                        action="{{ route('order-items.proof.decide', [$order, $orderItem, $latestVersion]) }}"
                        data-confirm-message="Confirm your decision for Artwork Version v{{ $latestVersion->version }}?">
                        @csrf
                        <label>Notes for print shop (optional)
                            <textarea name="customer_notes" rows="2" maxlength="1000" placeholder="Add approval notes or requested revisions...">{{ old('customer_notes') }}</textarea>
                        </label>
                        <div class="wb-toolbar">
                            <button class="button" name="decision" value="approved">Approve proof v{{ $latestVersion->version }}</button>
                            <button class="button button-secondary" name="decision" value="rejected">Reject & request revision</button>
                        </div>
                    </form>
                @endif
            </div>
        @endif
    </section>

    <section class="panel stack">
        <h2>Version-anchored proof & preflight history</h2>
        <p class="muted">Approving an earlier version is locked to that exact version ID and is automatically invalidated if a newer version is uploaded.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Version</th>
                        <th>Preflight</th>
                        <th>Proof status</th>
                        <th>Approved / Decided</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($versions as $version)
                        @php
                            $vCheck = $version->checks->first();
                            $vProof = $version->proofApprovals->firstWhere('order_item_id', $orderItem->id);
                        @endphp
                        <tr>
                            <td>
                                <span class="status status-published">v{{ $version->version }}</span>
                                @if ($loop->first)
                                    <div class="muted">Latest</div>
                                @endif
                            </td>
                            <td>
                                @if ($vCheck)
                                    <span class="status status-{{ $vCheck->result }}">{{ ucfirst($vCheck->result) }}</span>
                                @else
                                    <span class="status">Not checked</span>
                                @endif
                            </td>
                            <td>
                                @if ($vProof === null)
                                    <span class="status">Not sent</span>
                                @elseif ($vProof->isInvalidated())
                                    <span class="status status-invalidated">{{ ucfirst($vProof->decision) }}</span>
                                    <div class="muted">Invalidated by newer upload ({{ $vProof->invalidated_at?->format('Y-m-d H:i') }})</div>
                                @else
                                    <span class="status status-{{ $vProof->decision }}">{{ ucfirst($vProof->decision) }}</span>
                                @endif
                            </td>
                            <td>
                                @if ($vProof?->approved_at)
                                    {{ $vProof->approved_at->format('Y-m-d H:i') }}
                                    @if ($vProof->customer)
                                        <div class="muted">by {{ $vProof->customer->name }}</div>
                                    @endif
                                @elseif ($vProof?->sent_at)
                                    <span class="muted">Sent {{ $vProof->sent_at->format('Y-m-d H:i') }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if ($vProof?->customer_notes)
                                    <div><strong>Customer:</strong> {{ $vProof->customer_notes }}</div>
                                @endif
                                @if ($vProof?->proof_notes)
                                    <div><strong>Prepress:</strong> {{ $vProof->proof_notes }}</div>
                                @endif
                                @if (!$vProof?->customer_notes && !$vProof?->proof_notes)
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
@endsection
