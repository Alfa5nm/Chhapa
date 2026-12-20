@extends('layout')
@section('title', 'Purchasing & material requirements')
@section('content')
<header class="page-heading">
    <div>
        <p class="eyebrow">{{ $business->name }} · Purchasing, Receiving & Material Mapping (F10 + F09)</p>
        <h1>Purchasing & requirements</h1>
        <p class="muted">Manage verified suppliers, issue purchase orders with unit-aware quantity options, receive stock into the ledger, and map variant material rules.</p>
    </div>
</header>

<nav class="subnav-tabs" aria-label="Inventory management">
    <a class="button button-secondary" href="{{ route('inventory.index') }}">Inventory ledger</a>
    <a class="button button-secondary" href="{{ route('reservations.index') }}">Reservation board</a>
    <a class="button button-secondary active" href="{{ route('purchasing.index') }}">Purchasing & requirements</a>
</nav>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the purchasing input</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

<datalist id="supplier-location-options">
    @foreach ($commonLocations as $loc)
        <option value="{{ $loc }}"></option>
    @endforeach
</datalist>

@php
    $openPoCount = $purchaseOrders->getCollection()->filter(fn ($po) => $po->isReceivable())->count();
    $draftPoCount = $purchaseOrders->getCollection()->filter(fn ($po) => $po->isDraft())->count();
@endphp

<section class="po-stats" aria-label="Purchasing overview">
    <div class="po-stat-card">
        <span class="muted">Verified suppliers</span>
        <strong>{{ $suppliers->count() }}</strong>
    </div>
    <div class="po-stat-card">
        <span class="muted">Materials available</span>
        <strong>{{ $materials->count() }}</strong>
    </div>
    <div class="po-stat-card">
        <span class="muted">Open POs awaiting receipt</span>
        <strong>{{ $openPoCount }}</strong>
    </div>
    <div class="po-stat-card">
        <span class="muted">Variant material rules</span>
        <strong>{{ $requirements->count() }}</strong>
    </div>
</section>

<div class="stack po-sections">
    <section class="panel stack">
        <div class="wb-side-header">
            <div>
                <p class="eyebrow">New Purchase Order</p>
                <h2>Create purchase order</h2>
            </div>
            <a class="button button-secondary" href="{{ route('inventory.index') }}">+ Manage materials</a>
        </div>

        @if ($suppliers->isEmpty() || $materials->isEmpty())
            <p class="muted">Add at least one supplier below and one material on the <a href="{{ route('inventory.index') }}">Inventory ledger</a> before creating a purchase order.</p>
        @else
            <form class="stack"
                method="post"
                action="{{ route('purchasing.orders.store') }}"
                id="po-create-form"
                data-unit-presets="{{ json_encode($unitPresets, JSON_THROW_ON_ERROR) }}">
                @csrf
                <div class="po-supplier-select-wrap">
                    <label>Supplier
                        <select name="supplier_id" required>
                            <option value="">Choose a supplier</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>
                                    {{ $supplier->name }} — {{ $supplier->supply_type }} ({{ $supplier->location }})
                                </option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <div class="stack">
                    <div class="wb-side-header">
                        <strong>Order lines</strong>
                        <button type="button" class="button button-secondary" id="po-add-line">+ Add line</button>
                    </div>
                    <div id="po-lines-wrap" class="stack">
                        <div class="po-line-row" data-index="0">
                            <label>Material
                                <select name="lines[0][material_id]" class="po-material-select" required>
                                    <option value="">Choose material</option>
                                    @foreach ($materials as $material)
                                        <option value="{{ $material->id }}" data-unit="{{ $material->unit }}">
                                            {{ $material->name }} ({{ $material->unit }})
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Quick qty options
                                <select class="po-qty-preset">
                                    <option value="">Select material first</option>
                                </select>
                            </label>
                            <label>Ordered qty (<span class="po-unit-label">units</span>)
                                <input type="number" step="0.001" min="0.001" name="lines[0][ordered_quantity]" class="po-qty-input" required placeholder="50">
                            </label>
                            <label>Unit cost (BDT)
                                <input type="number" step="0.01" min="0" name="lines[0][unit_cost]" required placeholder="120.00">
                            </label>
                            <button type="button" class="text-button po-remove-line">Remove</button>
                        </div>
                    </div>
                </div>

                <div class="wb-toolbar">
                    <button class="button button-secondary" name="action" value="draft">Save as draft</button>
                    <button class="button" name="action" value="submit">Submit order</button>
                    @if ($draftPoCount > 0)
                        <span class="muted">Draft orders never affect inventory until submitted and received.</span>
                    @endif
                </div>
            </form>

            <template id="po-line-template">
                <div class="po-line-row">
                    <label>Material
                        <select data-field="material_id" class="po-material-select" required>
                            <option value="">Choose material</option>
                            @foreach ($materials as $material)
                                <option value="{{ $material->id }}" data-unit="{{ $material->unit }}">
                                    {{ $material->name }} ({{ $material->unit }})
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>Quick qty options
                        <select class="po-qty-preset">
                            <option value="">Select material first</option>
                        </select>
                    </label>
                    <label>Ordered qty (<span class="po-unit-label">units</span>)
                        <input type="number" step="0.001" min="0.001" data-field="ordered_quantity" class="po-qty-input" required placeholder="50">
                    </label>
                    <label>Unit cost (BDT)
                        <input type="number" step="0.01" min="0" data-field="unit_cost" required placeholder="120.00">
                    </label>
                    <button type="button" class="text-button po-remove-line">Remove</button>
                </div>
            </template>
        @endif
    </section>

    <section class="stack">
        <div class="wb-side-header">
            <div>
                <p class="eyebrow">Receiving Workflow</p>
                <h2>Purchase orders & receiving</h2>
            </div>
        </div>
        @if ($purchaseOrders->isEmpty())
            <p class="panel">No purchase orders recorded yet.</p>
        @else
            <div class="stack">
                @foreach ($purchaseOrders as $po)
                    @php
                        $statusClass = match ($po->status) {
                            'received' => 'published',
                            'partially_received', 'ordered' => 'open',
                            default => 'archived',
                        };
                    @endphp
                    <article class="panel stack">
                        <div class="po-card-head">
                            <div>
                                <p class="eyebrow">PO #{{ $po->id }} · {{ $po->supplier->name }} · {{ $po->supplier->location }}</p>
                                <div class="po-meta-line">
                                    <span class="status status-{{ $statusClass }}">{{ ucwords(str_replace('_', ' ', $po->status)) }}</span>
                                    <span class="price">৳{{ number_format($po->totalCost(), 2) }}</span>
                                    @if ($po->ordered_at)
                                        <span class="muted">Ordered {{ $po->ordered_at->format('M j, Y · H:i') }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="wb-toolbar">
                                @if ($po->isDraft())
                                    <form method="post" action="{{ route('purchasing.orders.submit', $po) }}">
                                        @csrf
                                        <button class="button">Submit order</button>
                                    </form>
                                @endif
                                @if (in_array($po->status, ['draft', 'ordered'], true))
                                    <form method="post" action="{{ route('purchasing.orders.cancel', $po) }}">
                                        @csrf
                                        <button class="text-button">Cancel PO</button>
                                    </form>
                                @endif
                            </div>
                        </div>

                        @if ($po->isDraft())
                            <p class="muted">Draft purchase order — does not increase inventory stock until submitted and confirmed as received.</p>
                        @endif

                        @if ($po->isReceivable())
                            <form class="stack po-receive-form" method="post" action="{{ route('purchasing.orders.receive', $po) }}">
                                @csrf
                                <div class="table-wrap">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th scope="col">Material</th>
                                                <th scope="col">Ordered</th>
                                                <th scope="col">Received</th>
                                                <th scope="col">Remaining</th>
                                                <th scope="col">Unit cost</th>
                                                <th scope="col">Receive now</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($po->lines as $line)
                                                @php $remaining = $line->remainingQuantity(); @endphp
                                                <tr>
                                                    <th scope="row">{{ $line->material->name }}</th>
                                                    <td>{{ rtrim(rtrim(number_format($line->ordered_quantity, 3, '.', ''), '0'), '.') }} {{ $line->material->unit }}</td>
                                                    <td>{{ rtrim(rtrim(number_format($line->received_quantity, 3, '.', ''), '0'), '.') }} {{ $line->material->unit }}</td>
                                                    <td><strong>{{ rtrim(rtrim(number_format($remaining, 3, '.', ''), '0'), '.') }} {{ $line->material->unit }}</strong></td>
                                                    <td>৳{{ number_format($line->unit_cost, 2) }}</td>
                                                    <td>
                                                        @if ($remaining > 0)
                                                            <input type="number"
                                                                class="po-receive-input"
                                                                step="0.001"
                                                                min="0"
                                                                max="{{ $remaining }}"
                                                                data-remaining="{{ $remaining }}"
                                                                name="quantities[{{ $line->id }}]"
                                                                value="0"
                                                                aria-label="Receive quantity for {{ $line->material->name }}">
                                                        @else
                                                            <span class="status status-published">Complete</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <div class="wb-toolbar">
                                    <button class="button">Confirm receipt into inventory</button>
                                    <button type="button" class="button button-secondary po-fill-remaining">Fill remaining quantities</button>
                                </div>
                            </form>
                        @else
                            <div class="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th scope="col">Material</th>
                                            <th scope="col">Ordered</th>
                                            <th scope="col">Received</th>
                                            <th scope="col">Remaining</th>
                                            <th scope="col">Unit cost</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($po->lines as $line)
                                            <tr>
                                                <th scope="row">{{ $line->material->name }}</th>
                                                <td>{{ rtrim(rtrim(number_format($line->ordered_quantity, 3, '.', ''), '0'), '.') }} {{ $line->material->unit }}</td>
                                                <td>{{ rtrim(rtrim(number_format($line->received_quantity, 3, '.', ''), '0'), '.') }} {{ $line->material->unit }}</td>
                                                <td>{{ rtrim(rtrim(number_format($line->remainingQuantity(), 3, '.', ''), '0'), '.') }} {{ $line->material->unit }}</td>
                                                <td>৳{{ number_format($line->unit_cost, 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
            @include('pagination', ['items' => $purchaseOrders])
        @endif
    </section>

    <section class="stack">
        <div>
            <p class="eyebrow">Vendor Directory</p>
            <h2>Suppliers</h2>
        </div>

        <form class="panel stack" method="post" action="{{ route('purchasing.suppliers.store') }}">
            @csrf
            <h3>Add new supplier</h3>
            <div class="form-grid">
                <label>Supplier name
                    <input name="name" maxlength="120" value="{{ old('name') }}" required placeholder="e.g. Dhaka Ceramics Supply">
                </label>
                <label>Supply category
                    <select name="supply_type" required>
                        @foreach ($supplyTypes as $type)
                            <option value="{{ $type }}" @selected(old('supply_type') === $type)>{{ $type }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Phone number
                    <input type="tel" name="phone" maxlength="30" value="{{ old('phone') }}" required placeholder="+8801711000240">
                </label>
                <label>Email address
                    <input type="email" name="email" maxlength="150" value="{{ old('email') }}" required placeholder="orders@supplier.com">
                </label>
                <label>Location
                    <input name="location" maxlength="255" list="supplier-location-options" value="{{ old('location') }}" required placeholder="e.g. Mirpur-10, Dhaka">
                </label>
            </div>
            <div><button class="button">Add supplier</button></div>
        </form>

        @if ($suppliers->isEmpty())
            <p class="panel muted">No suppliers added yet for {{ $business->name }}.</p>
        @else
            <div class="cards">
                @foreach ($suppliers as $supplier)
                    <article class="panel stack po-supplier-card">
                        <div class="wb-side-header">
                            <span class="status">{{ $supplier->supply_type }}</span>
                            <span class="muted">{{ $supplier->purchase_orders_count }} PO(s)</span>
                        </div>
                        <h3>{{ $supplier->name }}</h3>
                        <dl class="specs">
                            <dt>Location</dt><dd>{{ $supplier->location }}</dd>
                            <dt>Phone</dt><dd>{{ $supplier->phone }}</dd>
                            <dt>Email</dt><dd>{{ $supplier->email }}</dd>
                        </dl>

                        <details class="po-edit-details">
                            <summary>Edit supplier details</summary>
                            <form class="stack" style="margin-top: .75rem;" method="post" action="{{ route('purchasing.suppliers.update', $supplier) }}">
                                @csrf
                                @method('put')
                                <label>Name
                                    <input name="name" maxlength="120" value="{{ $supplier->name }}" required>
                                </label>
                                <label>Supply category
                                    <select name="supply_type" required>
                                        @foreach ($supplyTypes as $type)
                                            <option value="{{ $type }}" @selected($supplier->supply_type === $type)>{{ $type }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label>Phone
                                    <input type="tel" name="phone" maxlength="30" value="{{ $supplier->phone }}" required>
                                </label>
                                <label>Email
                                    <input type="email" name="email" maxlength="150" value="{{ $supplier->email }}" required>
                                </label>
                                <label>Location
                                    <input name="location" maxlength="255" list="supplier-location-options" value="{{ $supplier->location }}" required>
                                </label>
                                <div><button class="button button-secondary">Save changes</button></div>
                            </form>
                        </details>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    <section class="panel stack">
        <div>
            <p class="eyebrow">Bill of Materials (F09)</p>
            <h2>Variant material requirements</h2>
            <p class="muted">Define how much of each material is needed per unit of a product variant so reservations and production scheduling calculate exact job needs.</p>
        </div>

        @if ($variants->isEmpty() || $materials->isEmpty())
            <p class="muted">Create at least one product variant and one material before mapping requirements.</p>
        @else
            <form class="stack" method="post" action="{{ route('purchasing.requirements.store') }}">
                @csrf
                <div class="form-grid">
                    <label>Product variant
                        <select name="product_variant_id" required>
                            <option value="">Choose variant</option>
                            @foreach ($variants as $variant)
                                <option value="{{ $variant->id }}" @selected(old('product_variant_id') == $variant->id)>
                                    {{ $variant->product->name }} — {{ $variant->size }} ({{ $variant->method }})
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>Material
                        <select name="material_id" required>
                            <option value="">Choose material</option>
                            @foreach ($materials as $material)
                                <option value="{{ $material->id }}" @selected(old('material_id') == $material->id)>
                                    {{ $material->name }} ({{ $material->unit }})
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>Quantity per unit
                        <input type="number" step="0.001" min="0.001" name="quantity_per_unit" value="{{ old('quantity_per_unit', '1') }}" required>
                    </label>
                </div>
                <div><button class="button">Save material rule</button></div>
            </form>
        @endif

        @if ($requirements->isEmpty())
            <p class="muted">No variant material rules defined yet.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Product & Variant</th>
                            <th scope="col">Material</th>
                            <th scope="col">Per unit</th>
                            <th scope="col">Example (min qty)</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($requirements as $req)
                            <tr>
                                <th scope="row">{{ $req->variant->product->name }} · {{ $req->variant->size }}</th>
                                <td>{{ $req->material->name }}</td>
                                <td>{{ rtrim(rtrim(number_format($req->quantity_per_unit, 3, '.', ''), '0'), '.') }} {{ $req->material->unit }}</td>
                                <td>
                                    {{ $req->variant->min_quantity }} units →
                                    <strong>{{ rtrim(rtrim(number_format($req->neededForQuantity((int) $req->variant->min_quantity), 3, '.', ''), '0'), '.') }} {{ $req->material->unit }}</strong>
                                </td>
                                <td>
                                    <form method="post" action="{{ route('purchasing.requirements.destroy', $req) }}">
                                        @csrf
                                        @method('delete')
                                        <button class="text-button">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
@endsection
