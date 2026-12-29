@extends('layout')
@section('title', 'Design Feedback · Order #' . $order->id)
@section('content')
<a class="back" href="{{ route('order-items.artwork.index', [$order, $orderItem]) }}">← Back to artwork history</a>

<header class="page-heading">
    <div>
        <p class="eyebrow">Version-Anchored Design Feedback (F25) · {{ $order->business->name }}</p>
        <h1>Order #{{ $order->id }} · {{ $orderItem->variant->product->name }}</h1>
        <p class="muted">Every comment thread stays anchored to the exact ArtworkVersion it reviewed so revision history never drifts.</p>
    </div>
    @if ($selectedVersion && $selectedVersion->project)
        <div>
            <a class="button button-secondary" href="{{ route('designs.show', $selectedVersion->project) }}">Revise in Design Whiteboard</a>
        </div>
    @elseif (auth()->user()->id === $order->user_id)
        <div>
            <a class="button button-secondary" href="{{ route('designs.index') }}">Open Design Whiteboard</a>
        </div>
    @endif
</header>

<nav class="subnav-tabs" aria-label="Order item review workflow">
    <a class="button button-secondary" href="{{ route('order-items.artwork.index', [$order, $orderItem]) }}">Artwork history</a>
    @can('reviewArtwork', $order)
        <a class="button button-secondary" href="{{ route('order-items.preflight.show', [$order, $orderItem]) }}">Preflight review</a>
    @endcan
    <a class="button button-secondary active" href="{{ route('order-items.feedback.index', [$order, $orderItem]) }}">Design feedback</a>
    <a class="button button-secondary" href="{{ route('order-items.proof.show', [$order, $orderItem]) }}">Proof approval</a>
</nav>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check your feedback submission</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

@if ($versions->isEmpty())
    <section class="panel stack">
        <h2>No artwork versions uploaded yet</h2>
        <p class="muted">Upload an artwork version on this order item before starting a version-anchored feedback thread.</p>
        <div>
            <a class="button" href="{{ route('order-items.artwork.index', [$order, $orderItem]) }}">Open artwork upload</a>
        </div>
    </section>
@else
    <section class="panel stack" style="margin-bottom: 1.25rem;">
        <h2>Active artwork version for new feedback</h2>
        <div class="wb-toolbar">
            @foreach ($versions as $version)
                @php $isSelected = $selectedVersion && $selectedVersion->id === $version->id; @endphp
                <a class="button button-secondary {{ $isSelected ? 'active' : '' }}"
                    href="{{ route('order-items.feedback.index', [$order, $orderItem, 'version_id' => $version->id]) }}">
                    v{{ $version->version }} {{ $loop->first ? '(Latest)' : '' }}
                </a>
            @endforeach
        </div>
    </section>

    @if ($selectedVersion)
        @if ($layoutWarnings !== [])
            <section class="notice error stack" role="status">
                <strong>Automated layout warnings detected on v{{ $selectedVersion->version }}</strong>
                <ul class="warning-list">
                    @foreach ($layoutWarnings as $warning)
                        <li>{{ $warning['message'] }}</li>
                    @endforeach
                </ul>
                @if ($selectedVersion->project)
                    <div>
                        <a class="button button-secondary" href="{{ route('designs.show', $selectedVersion->project) }}">Fix layout in Design Whiteboard →</a>
                    </div>
                @endif
            </section>
        @endif

        @can('commentOnFeedback', $order)
            <section class="panel stack" style="margin-bottom: 1.25rem;">
                <h2>New feedback thread for Artwork Version v{{ $selectedVersion->version }}</h2>
                <form class="stack" method="post" action="{{ route('order-items.feedback.store', [$order, $orderItem, $selectedVersion]) }}">
                    @csrf
                    <label>Feedback comment
                        <textarea name="body" rows="3" maxlength="2000" required placeholder="Describe requested design adjustments, bleed/margin notes, or resolution issues...">{{ old('body') }}</textarea>
                    </label>

                    @can('reviewArtwork', $order)
                        <fieldset class="panel stack" style="background: var(--paper);">
                            <legend><strong>Flag basic layout issues (optional)</strong></legend>
                            <div class="form-grid">
                                @foreach ($layoutFlags as $code => $label)
                                    <label class="checkbox-inline">
                                        <input type="checkbox" name="layout_flags[]" value="{{ $code }}" @checked(in_array($code, (array) old('layout_flags', []), true))>
                                        <span>{{ $label }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @if ($layoutWarnings !== [])
                                <label class="checkbox-inline">
                                    <input type="checkbox" name="include_auto_warnings" value="1" checked>
                                    <span>Attach detected element/resolution warnings from v{{ $selectedVersion->version }}</span>
                                </label>
                            @endif
                        </fieldset>
                    @endcan

                    <div>
                        <button class="button">Post feedback on v{{ $selectedVersion->version }}</button>
                    </div>
                </form>
            </section>
        @endcan
    @endif

    <section class="stack">
        <div class="wb-side-header">
            <h2>Feedback threads ({{ $threads->count() }})</h2>
            <div class="wb-toolbar">
                <button type="button" class="button button-secondary feedback-filter-btn active" data-filter="all">All</button>
                <button type="button" class="button button-secondary feedback-filter-btn" data-filter="selected">Selected version</button>
                <button type="button" class="button button-secondary feedback-filter-btn" data-filter="open">Open</button>
                <button type="button" class="button button-secondary feedback-filter-btn" data-filter="resolved">Resolved</button>
            </div>
        </div>

        @if ($threads->isEmpty())
            <p class="panel muted">No design feedback threads yet for this order item.</p>
        @else
            @foreach ($threads as $thread)
                @php
                    $isForSelected = $selectedVersion && $thread->artwork_version_id === $selectedVersion->id;
                @endphp
                <article class="panel stack feedback-thread-card"
                    data-state="{{ $thread->state }}"
                    data-selected-version="{{ $isForSelected ? '1' : '0' }}">
                    <div class="wb-side-header">
                        <div class="wb-toolbar">
                            <span class="status status-published">Artwork v{{ $thread->artworkVersion->version }}</span>
                            <span class="status status-{{ $thread->state }}">{{ ucfirst($thread->state) }}</span>
                            <span class="muted">Started by {{ $thread->author?->name ?? 'User' }} · {{ $thread->created_at?->format('Y-m-d H:i') }}</span>
                        </div>

                        @can('reviewArtwork', $order)
                            <div class="wb-toolbar">
                                @if ($thread->isOpen())
                                    <form method="post" action="{{ route('feedback.resolve', $thread) }}">
                                        @csrf
                                        @method('patch')
                                        <button class="button button-secondary">Mark resolved</button>
                                    </form>
                                @else
                                    <form method="post" action="{{ route('feedback.reopen', $thread) }}">
                                        @csrf
                                        @method('patch')
                                        <button class="button button-secondary">Reopen thread</button>
                                    </form>
                                @endif
                            </div>
                        @endcan
                    </div>

                    @if (is_array($thread->layout_warnings) && $thread->layout_warnings !== [])
                        <div class="notice error" style="margin-bottom: 0;">
                            <strong>Flagged layout issues (v{{ $thread->artworkVersion->version }}):</strong>
                            <ul class="warning-list">
                                @foreach ($thread->layout_warnings as $warning)
                                    <li>{{ $warning['message'] ?? ($warning['code'] ?? '') }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($thread->isResolved() && $thread->resolver)
                        <p class="muted">Resolved by {{ $thread->resolver->name }} on {{ $thread->resolved_at?->format('Y-m-d H:i') }}.</p>
                    @endif

                    <div class="stack">
                        @foreach ($thread->comments as $comment)
                            <div class="feedback-comment">
                                <div class="feedback-comment-head">
                                    <strong>{{ $comment->author?->name ?? 'User' }}</strong>
                                    <span class="muted">
                                        {{ $comment->created_at?->format('Y-m-d H:i') }}
                                        @if ($comment->isEdited())
                                            · (edited)
                                        @endif
                                    </span>
                                </div>
                                <p>{{ $comment->body }}</p>

                                @can('update', $comment)
                                    <div style="margin-top: .4rem;">
                                        <button type="button" class="text-button feedback-edit-toggle" data-comment-id="{{ $comment->id }}">Edit comment</button>
                                        <form id="edit-comment-form-{{ $comment->id }}" class="stack" hidden method="post" action="{{ route('feedback-comments.update', $comment) }}" style="margin-top: .5rem;">
                                            @csrf
                                            @method('patch')
                                            <textarea name="body" rows="2" maxlength="2000" required>{{ $comment->body }}</textarea>
                                            <div>
                                                <button class="button button-secondary">Save edit</button>
                                            </div>
                                        </form>
                                    </div>
                                @endcan
                            </div>
                        @endforeach
                    </div>

                    @can('commentOnFeedback', $order)
                        <form class="stack" method="post" action="{{ route('feedback.comments.store', $thread) }}">
                            @csrf
                            <label>Reply to v{{ $thread->artworkVersion->version }} thread
                                <textarea name="body" rows="2" maxlength="2000" required placeholder="Add a reply..."></textarea>
                            </label>
                            <div>
                                <button class="button button-secondary">Post reply</button>
                            </div>
                        </form>
                    @endcan
                </article>
            @endforeach
        @endif
    </section>
@endif
@endsection
