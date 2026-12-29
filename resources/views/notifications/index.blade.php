@extends('layout')
@section('title', 'Notifications')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">Order & Change Alerts (F16)</p>
        <h1>Notifications</h1>
        <p class="muted">Stay updated on incoming customer change requests and approval or rejection decisions without checking manually.</p>
    </div>
    @if ($unreadCount > 0)
        <form method="post" action="{{ route('notifications.read-all') }}">
            @csrf
            <button class="button button-secondary">Mark all as read ({{ $unreadCount }})</button>
        </form>
    @endif
</header>

@if ($notifications->isEmpty())
    <p class="panel muted">You have no notifications yet.</p>
@else
    <div class="stack">
        @foreach ($notifications as $notification)
            @php
                $data = $notification->data ?? [];
                $isUnread = $notification->read_at === null;
                $decision = $data['decision'] ?? 'pending';
            @endphp
            <article class="panel stack {{ $isUnread ? 'notif-unread-card' : '' }}">
                <div class="po-card-head">
                    <div>
                        <div class="po-meta-line">
                            <span class="status status-{{ $decision }}">{{ ucfirst($data['event'] ?? $decision) }}</span>
                            @if ($isUnread)
                                <span class="status status-pending">Unread</span>
                            @else
                                <span class="muted">Read</span>
                            @endif
                            <span class="muted">{{ $notification->created_at?->diffForHumans() }} · {{ $data['business_name'] ?? '' }}</span>
                        </div>
                        <h2 style="margin-top: .45rem; font-size: 1.2rem;">{{ $data['title'] ?? 'Order update' }}</h2>
                        <p>{{ $data['message'] ?? '' }}</p>
                    </div>
                    <div class="wb-toolbar">
                        @if (! empty($data['url']))
                            <form method="post" action="{{ route('notifications.read', $notification->id) }}">
                                @csrf
                                <input type="hidden" name="redirect_to" value="{{ $data['url'] }}">
                                <button class="button">{{ $isUnread ? 'Open & mark read' : 'View change request' }}</button>
                            </form>
                        @endif
                        @if ($isUnread)
                            <form method="post" action="{{ route('notifications.read', $notification->id) }}">
                                @csrf
                                <button class="button button-secondary">Mark read</button>
                            </form>
                        @endif
                    </div>
                </div>
            </article>
        @endforeach
    </div>
    @include('pagination', ['items' => $notifications])
@endif
@endsection
