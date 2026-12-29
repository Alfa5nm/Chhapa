@php
    $now = now();
    $status = $machine->currentStatus();
    [$open, $past] = $machine->downtimes->partition(fn ($window) => $window->ends_at > $now);
@endphp
<div data-availability="{{ $machine->id }}" data-status="{{ $status }}" aria-live="polite">
    <span class="status status-{{ $status === 'Active' ? 'passed' : 'warning' }}">{{ $status }}</span>
    @forelse ($open as $window)
        @php($next = $window->starts_at > $now ? $window->starts_at : $window->ends_at)
        <p data-transition="{{ $next->getTimestamp() }}">
            <strong>{{ $window->starts_at > $now ? 'Upcoming' : 'In progress' }}</strong>
            · {{ $window->reason }} · {{ $window->starts_at->format('d M Y H:i') }} – {{ $window->ends_at->format('d M Y H:i') }}
        </p>
    @empty
        <p class="muted">No current or upcoming downtime.</p>
    @endforelse
    @if ($past->isNotEmpty())
        <details>
            <summary>Completed maintenance ({{ $past->count() }})</summary>
            @foreach ($past->reverse() as $window)
                <p>{{ $window->reason }} · {{ $window->starts_at->format('d M Y H:i') }} – {{ $window->ends_at->format('d M Y H:i') }}</p>
            @endforeach
        </details>
    @endif
</div>
