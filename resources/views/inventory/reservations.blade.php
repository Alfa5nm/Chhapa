@extends('layout')
@section('title', 'Reservation board')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">{{ $business->name }} · Material Requirement & Reservation (F09)</p>
        <h1>Reservation board</h1>
        <p class="muted">Reserve available material stock atomically for production work without allowing available stock to drop below zero.</p>
    </div>
</header>

<nav class="subnav-tabs" aria-label="Inventory management">
    <a class="button button-secondary" href="{{ route('inventory.index') }}">Inventory ledger</a>
    <a class="button button-secondary active" href="{{ route('reservations.index') }}">Reservation board</a>
</nav>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Could not complete reservation</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

<section class="panel stack">
    <h2>Reserve material stock</h2>
    <form class="stack" method="post" action="{{ route('reservations.store') }}">
        @csrf
        <div class="form-grid">
            <label>Material
                <select name="material_id" required>
                    <option value="">Choose a material</option>
                    @foreach ($materials as $material)
                        @php
                            $onHand = round((float) ($material->on_hand_sum ?? 0), 3);
                            $reserved = round((float) ($material->active_reserved_sum ?? 0), 3);
                            $available = round($onHand - $reserved, 3);
                        @endphp
                        <option value="{{ $material->id }}" @selected(old('material_id') == $material->id)>
                            {{ $material->name }} (Available: {{ rtrim(rtrim(number_format($available, 3, '.', ''), '0'), '.') }} {{ $material->unit }})
                        </option>
                    @endforeach
                </select>
            </label>
            <label>Quantity to reserve
                <input type="number" step="0.001" min="0.001" name="quantity" value="{{ old('quantity') }}" required>
            </label>
            <label>Order item (optional)
                <select name="order_item_id">
                    <option value="">None / manual job</option>
                    @foreach ($orderItems as $item)
                        <option value="{{ $item->id }}" @selected(old('order_item_id') == $item->id)>
                            Order #{{ $item->order_id }} · {{ $item->variant->product->name }} ({{ $item->quantity }} pcs)
                        </option>
                    @endforeach
                </select>
            </label>
            <label>Production job ID (optional)
                <input type="number" min="1" name="production_job_id" value="{{ old('production_job_id') }}" placeholder="Optional">
            </label>
        </div>
        <div><button class="button">Reserve stock</button></div>
    </form>
</section>

<section class="stack" style="margin-top: 1.5rem;">
    <div class="wb-side-header">
        <h2>Reservations</h2>
        <form class="wb-toolbar" method="get" action="{{ route('reservations.index') }}">
            <label style="display:flex; align-items:center; gap:.45rem;">Status
                <select name="status">
                    <option value="">All</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status }}" @selected($statusFilter === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-secondary">Filter</button>
        </form>
    </div>

    @if ($reservations->isEmpty())
        <p class="panel">No material reservations found.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Material</th>
                        <th scope="col">Quantity</th>
                        <th scope="col">Linked Job / Order Item</th>
                        <th scope="col">Status</th>
                        <th scope="col">Reserved by</th>
                        <th scope="col">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($reservations as $reservation)
                        <tr>
                            <td>#{{ $reservation->id }}</td>
                            <td>{{ $reservation->material->name }}</td>
                            <td>{{ rtrim(rtrim(number_format((float) $reservation->quantity, 3, '.', ''), '0'), '.') }} {{ $reservation->material->unit }}</td>
                            <td>
                                @if ($reservation->production_job_id)
                                    Job #{{ $reservation->production_job_id }}
                                @elseif ($reservation->orderItem)
                                    Order #{{ $reservation->orderItem->order_id }} · {{ $reservation->orderItem->variant->product->name }}
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <span class="status status-{{ $reservation->status === 'active' ? 'open' : ($reservation->status === 'consumed' ? 'resolved' : 'archived') }}">
                                    {{ ucfirst($reservation->status) }}
                                </span>
                            </td>
                            <td>{{ $reservation->creator->name }}</td>
                            <td>
                                @if ($reservation->isActive())
                                    <form method="post" action="{{ route('reservations.release', $reservation) }}">
                                        @csrf
                                        <button class="button button-secondary">Release</button>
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
        @include('pagination', ['items' => $reservations])
    @endif
</section>
@endsection
