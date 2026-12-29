@extends('layout')
@section('title', 'Machine availability')
@section('content')
    <header class="page-heading">
        <h1>Machine availability</h1>
        <a href="{{ route('workflows.index') }}">Production workflows</a>
    </header>
    @if ($errors->any())
        <p role="alert" class="notice">{{ $errors->first() }}</p>
    @endif
    <form class="panel nav-links" method="post" action="{{ route('machines.store') }}">
        @csrf
        <label>Machine name<input name="name" maxlength="100" required></label>
        <button class="button">Register machine</button>
    </form>
    <p class="muted">Leave the manual status on Active for timed maintenance. Other settings stay in effect until staff change them.</p>
    @foreach ($machines as $machine)
        <section class="panel">
            <div class="page-heading">
                <h2>{{ $machine->name }}</h2>
                <form class="nav-links" method="post" action="{{ route('machines.status', $machine) }}">
                    @csrf
                    @method('PATCH')
                    <label>Manual status<select name="status">
                            @foreach (App\Models\Machine::STATUSES as $status)
                                <option value="{{ $status }}" @selected($status === $machine->status)>
                                    {{ ucfirst($status) }}</option>
                            @endforeach
                        </select></label>
                    <button class="text-button">Update status</button>
                </form>
            </div>
            @forelse ($machine->capabilities as $capability)
                <p>{{ $capability->method }} · up to {{ (float) $capability->max_width }} ×
                    {{ (float) $capability->max_height }} mm</p>
            @empty
                <p>No printing methods assigned.</p>
            @endforelse
            <details>
                <summary>Add or update print limits</summary>
                <form class="form-grid" method="post"
                    action="{{ route('machines.capability', $machine) }}">
                    @csrf
                    <label>Suggested limits
                        <select data-preset>
                            <option value="">Custom</option>
                            <option value="Sublimation,220,95">Mug press · 220 × 95</option>
                            <option value="Digital printing,420,594">Poster printer · 420 × 594</option>
                            <option value="Screen printing,280,350">Screen press · 280 × 350</option>
                            <option value="DTG,280,350">Garment printer · 280 × 350</option>
                        </select>
                    </label>
                    <label>Method<select name="method">
                            @foreach ($methods as $method)
                                <option>{{ $method }}</option>
                            @endforeach
                        </select></label>
                    <label>Max width (mm)<input type="number" step=".01" min=".01" name="max_width"
                            required></label>
                    <label>Max height (mm)<input type="number" step=".01" min=".01"
                            name="max_height" required></label>
                    <button class="button">Save limits</button>
                </form>
            </details>
            <h3>Maintenance calendar · Dhaka (UTC+6)</h3>
            @include('equipment.downtime', ['manage' => true])
            <form class="form-grid" method="post" action="{{ route('machines.maintenance', $machine) }}">
                @csrf
                <input type="hidden" name="timezone" value="Asia/Dhaka">
                <label>Start<input type="datetime-local" name="starts_at" required></label>
                <label>End<input type="datetime-local" name="ends_at" required></label>
                <label>Reason<input name="reason" maxlength="255" required></label>
                <button class="button">Schedule maintenance</button>
            </form>
        </section>
    @endforeach
    <script src="{{ asset('js/machine-availability.js') }}" data-url="{{ route('machines.availability', ['manage' => 1]) }}"
            data-now="{{ now()->getTimestampMs() }}" defer></script>
@endsection
