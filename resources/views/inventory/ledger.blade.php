@extends('layout')
@section('title', 'Inventory ledger')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">{{ $business->name }} · Material Inventory Ledger (F08)</p>
        <h1>Inventory ledger</h1>
        <p class="muted">Stock balances are derived from posted receipts, usage, returns, and audited corrections minus active reservations.</p>
    </div>
</header>

<nav class="subnav-tabs" aria-label="Inventory management">
    <a class="button button-secondary active" href="{{ route('inventory.index') }}">Inventory ledger</a>
    <a class="button button-secondary" href="{{ route('reservations.index') }}">Reservation board</a>
</nav>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the inventory input</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

@if ($canMutateInventory)
    <div class="cards">
        <section class="panel stack">
            <h2>Add material</h2>
            <form class="stack" method="post" action="{{ route('inventory.materials.store') }}">
                @csrf
                <div class="form-grid">
                    <label>Material name
                        <input name="name" maxlength="120" value="{{ old('name') }}" required placeholder="e.g. 11 oz Ceramic Mug Blank">
                    </label>
                    <label>Unit
                        <select name="unit" required>
                            @foreach ($units as $unit)
                                <option value="{{ $unit }}" @selected(old('unit') === $unit)>{{ $unit }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div><button class="button">Add material</button></div>
            </form>
        </section>

        <section class="panel stack">
            <h2>Record stock movement</h2>
            <form class="stack" method="post" action="{{ route('inventory.movements.store') }}">
                @csrf
                <div class="form-grid">
                    <label>Material
                        <select name="material_id" required>
                            <option value="">Choose a material</option>
                            @foreach ($materials as $material)
                                <option value="{{ $material->id }}" @selected(old('material_id') == $material->id)>
                                    {{ $material->name }} ({{ $material->unit }})
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>Movement type
                        <select name="type" required>
                            @foreach ($types as $type)
                                <option value="{{ $type }}" @selected(old('type') === $type)>{{ ucfirst($type) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Quantity (corrections allow + or -)
                        <input type="number" step="0.001" name="quantity" value="{{ old('quantity') }}" required>
                    </label>
                    <label>Production job ID (optional)
                        <input type="number" min="1" name="production_job_id" value="{{ old('production_job_id') }}" placeholder="Optional">
                    </label>
                </div>
                <label>Reason (required for audit trail)
                    <input name="reason" maxlength="500" value="{{ old('reason') }}" required placeholder="e.g. Supplier delivery #104 or damaged count correction">
                </label>
                <div><button class="button">Post movement</button></div>
            </form>
        </section>
    </div>
@endif

<section class="stack" style="margin-top: 1.5rem;">
    <h2>Current material balances</h2>
    @if ($materials->isEmpty())
        <p class="panel">No materials registered yet for {{ $business->name }}.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Material</th>
                        <th scope="col">Unit</th>
                        <th scope="col">On hand</th>
                        <th scope="col">Reserved</th>
                        <th scope="col">Available</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($materials as $material)
                        @php
                            $onHand = round((float) ($material->on_hand_sum ?? 0), 3);
                            $reserved = round((float) ($material->active_reserved_sum ?? 0), 3);
                            $available = round($onHand - $reserved, 3);
                        @endphp
                        <tr>
                            <th scope="row">{{ $material->name }}</th>
                            <td>{{ $material->unit }}</td>
                            <td>{{ rtrim(rtrim(number_format($onHand, 3, '.', ''), '0'), '.') }}</td>
                            <td>{{ rtrim(rtrim(number_format($reserved, 3, '.', ''), '0'), '.') }}</td>
                            <td><strong>{{ rtrim(rtrim(number_format($available, 3, '.', ''), '0'), '.') }} {{ $material->unit }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="stack" style="margin-top: 1.5rem;">
    <h2>Movement ledger</h2>
    @if ($movements->isEmpty())
        <p class="panel">No stock movements posted yet.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">When</th>
                        <th scope="col">Material</th>
                        <th scope="col">Type</th>
                        <th scope="col">Quantity</th>
                        <th scope="col">Reason</th>
                        <th scope="col">Recorded by</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($movements as $movement)
                        <tr>
                            <td>{{ $movement->occurred_at?->format('Y-m-d H:i') }}</td>
                            <td>{{ $movement->material->name }}</td>
                            <td><span class="status">{{ ucfirst($movement->type) }}</span></td>
                            <td>
                                @php $formattedQty = rtrim(rtrim(number_format((float) $movement->quantity, 3, '.', ''), '0'), '.'); @endphp
                                {{ $movement->quantity > 0 ? '+' . $formattedQty : $formattedQty }} {{ $movement->material->unit }}
                            </td>
                            <td>{{ $movement->reason }}</td>
                            <td>{{ $movement->recorder->name }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('pagination', ['items' => $movements])
    @endif
</section>
@endsection
