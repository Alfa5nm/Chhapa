@php
    $now = now();
    $zone = ($manage ?? false) ? 'Asia/Dhaka' : config('app.timezone');
    $status = $machine->currentStatus();
    [$open, $past] = $machine->downtimes->partition(fn ($window) => $window->ends_at > $now);
@endphp
<div data-availability="{{ $machine->id }}" data-status="{{ $status }}" aria-live="polite">
    <span class="status status-{{ $status === 'Active' ? 'passed' : 'warning' }}">{{ $status }}</span>
    @if ($manage ?? false)
        @php($opening = $machine->nextOpening())
        @if ($opening)
            @php($transition = $opening->isFuture() ? $opening : $machine->schedules->first()?->starts_at)
            <p @if ($transition) data-transition="{{ $transition->timestamp }}" @endif>
                Next available · {{ $opening->isFuture() ? $opening->timezone($zone)->format('d M Y H:i') : 'Now' }}
            </p>
        @else
            <p>Resume manually to allow new bookings.</p>
        @endif
        <div class="maintenance-week" aria-label="Maintenance this week in Dhaka">
            @foreach ($machine->maintenanceWeek() as $date => $blocked)
                <span @class(['has-maintenance' => $blocked])>{{ $date }}<br>{{ $blocked ? 'Service' : '—' }}</span>
            @endforeach
        </div>
    @endif
    @forelse ($open as $window)
        @php($next = $window->starts_at > $now ? $window->starts_at : $window->ends_at)
        <p data-transition="{{ $next->getTimestamp() }}">
            <strong>{{ $window->starts_at > $now ? 'Upcoming' : 'In progress' }}</strong>
            · {{ $window->reason }} · {{ $window->starts_at->copy()->timezone($zone)->format('d M Y H:i') }} – {{ $window->ends_at->copy()->timezone($zone)->format('d M Y H:i') }}
        </p>
        @if (($manage ?? false) && $window->starts_at > $now)
            <details data-edit>
                <summary>Edit or cancel maintenance</summary>
                <form class="form-grid" method="post" action="{{ route('machines.reschedule', [$machine, $window]) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="timezone" value="Asia/Dhaka">
                    <label>Start<input type="datetime-local" name="starts_at" value="{{ $window->starts_at->copy()->timezone($zone)->format('Y-m-d\TH:i') }}" required></label>
                    <label>End<input type="datetime-local" name="ends_at" value="{{ $window->ends_at->copy()->timezone($zone)->format('Y-m-d\TH:i') }}" required></label>
                    <label>Reason<input name="reason" maxlength="255" value="{{ $window->reason }}" required></label>
                    <button class="button">Save changes</button>
                </form>
                <form method="post" action="{{ route('machines.cancel', [$machine, $window]) }}" data-cancel>
                    @csrf
                    @method('DELETE')
                    <button class="text-button">Cancel maintenance</button>
                </form>
            </details>
        @endif
    @empty
        <p class="muted">No current or upcoming downtime.</p>
    @endforelse
    @if ($past->isNotEmpty())
        <details data-history>
            <summary>Completed maintenance ({{ $past->count() }})</summary>
            @foreach ($past->reverse() as $window)
                <p>{{ $window->reason }} · {{ $window->starts_at->copy()->timezone($zone)->format('d M Y H:i') }} – {{ $window->ends_at->copy()->timezone($zone)->format('d M Y H:i') }}</p>
            @endforeach
        </details>
    @endif
</div>
