@extends('layout')
@section('title', $scopeTitle)
@section('content')
@if ($scopeProject)
    <a class="back" href="{{ route('designs.show', $scopeProject) }}">← Back to whiteboard</a>
@elseif ($scopeOrderItem)
    <a class="back" href="{{ route('artwork.index') }}">← All artwork history</a>
@endif

<header class="page-heading">
    <div>
        <p class="eyebrow">Artwork Version Management (F05)</p>
        <h1>{{ $scopeTitle }}</h1>
        <p class="muted">All uploaded artwork files and canvas snapshots are stored privately and retain immutable version history.</p>
    </div>
</header>

@if ($scopeOrderItem)
    <a href="{{ route('orders.show', $scopeOrderItem->order) }}">Open order and next steps</a>
    @if (session('automaticChecks.id') === $versions->first()?->id && session()->has('automaticChecks'))
        <details open>
            <summary>Automatic artwork checks</summary>
            @foreach (session('automaticChecks.findings') as $key => $finding)
                <p><strong>{{ App\Models\ArtworkCheck::CHECK_LABELS[$key] }} · {{ ucfirst($finding['status']) }}</strong>
                    {{ $finding['message'] }}</p>
            @endforeach
        </details>
    @endif
    <nav class="subnav-tabs" aria-label="Order item review workflow">
        <a class="button button-secondary active" href="{{ route('order-items.artwork.index', [$scopeOrderItem->order, $scopeOrderItem]) }}">Artwork history</a>
        @can('reviewArtwork', $scopeOrderItem->order)
            <a class="button button-secondary" href="{{ route('order-items.preflight.show', [$scopeOrderItem->order, $scopeOrderItem]) }}">Preflight review</a>
        @endcan
        @can('view', $scopeOrderItem->order)
            <a class="button button-secondary" href="{{ route('order-items.feedback.index', [$scopeOrderItem->order, $scopeOrderItem]) }}">Design feedback</a>
        @endcan
        <a class="button button-secondary" href="{{ route('order-items.proof.show', [$scopeOrderItem->order, $scopeOrderItem]) }}">Proof approval</a>
    </nav>
@endif

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the uploaded file</strong>
        <ul>
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </section>
@endif

@if ($scopeProject || $scopeOrderItem)
    @if ($canUploadToScope)
        <section class="panel stack">
            <h2>Upload replacement artwork version</h2>
            <p class="muted">Uploading a replacement file creates a new version (v{{ ($versions->max('version') ?? 0) + 1 }}) while preserving every previous version and file.</p>
            <form class="stack"
                method="post"
                enctype="multipart/form-data"
                action="{{ $scopeOrderItem ? route('order-items.artwork.store', [$scopeOrderItem->order, $scopeOrderItem]) : route('designs.versions.store', $scopeProject) }}">
                @csrf
                <div class="form-grid">
                    <label>Artwork file (PNG, JPG, SVG, or PDF, max 10 MB)
                        <input type="file" name="file" accept=".png,.jpg,.jpeg,.svg,.pdf,image/png,image/jpeg,image/svg+xml,application/pdf" required>
                    </label>
                    <label>Version notes (optional)
                        <input name="notes" maxlength="500" value="{{ old('notes') }}" placeholder="e.g. Updated bleed margins">
                    </label>
                    @if ($scopeProject && $orderItems->isNotEmpty())
                        <label>Link to order item (optional)
                            <select name="order_item_id">
                                <option value="">Project version only</option>
                                @foreach ($orderItems as $item)
                                    <option value="{{ $item->id }}">
                                        Order #{{ $item->order_id }} — {{ $item->variant->product->name }} ({{ $item->variant->size }})
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                </div>
                <div>
                    <button class="button">Upload new version</button>
                </div>
            </form>
        </section>
    @endif

    <section class="stack" style="margin-top: 1.5rem;">
        <h2>Version history</h2>
        @if ($versions->isEmpty())
            <p class="panel">No artwork versions recorded yet for this item.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Version</th>
                            <th>Preview / File</th>
                            <th>Type & Size</th>
                            <th>Uploaded by</th>
                            <th>Notes</th>
                            <th>Recorded</th>
                            <th>Download</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($versions as $version)
                            <tr>
                                <td><span class="status status-published">v{{ $version->version }}</span></td>
                                <td>
                                    @if ($version->isRasterPreviewable())
                                        <img class="artwork-thumb" src="{{ route('artwork-versions.download', ['version' => $version, 'inline' => 1]) }}" alt="Artwork v{{ $version->version }} preview">
                                    @endif
                                    <div>{{ $version->original_name ?? 'snapshot.png' }}</div>
                                </td>
                                <td>
                                    <div>{{ $version->mime_type ?? 'image/png' }}</div>
                                    <div class="muted">{{ $version->file_size ? number_format($version->file_size / 1024, 1) . ' KB' : '—' }}</div>
                                </td>
                                <td>{{ $version->uploader?->name ?? 'System' }}</td>
                                <td>{{ $version->notes ?: '—' }}</td>
                                <td>{{ $version->created_at?->format('Y-m-d H:i') }}</td>
                                <td>
                                    <a class="button button-secondary" href="{{ route('artwork-versions.download', $version) }}">Download</a>
                                    @can('viewMockup', $version)
                                        <a class="button button-secondary" href="{{ route('mockups.show', $version) }}">Mockup</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@else
    <div class="stack">
        <section class="panel stack">
            <h2>Order item artwork histories</h2>
            @if ($orderItems->isEmpty())
                <p class="muted">No orders found for your account or printing business.</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Product & Variant</th>
                                <th>Business</th>
                                <th>Latest Version</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($orderItems as $item)
                                @php $latest = $item->artworkVersions->first(); @endphp
                                <tr>
                                    <td>#{{ $item->order_id }} ({{ $item->order->customer->name }})</td>
                                    <td>{{ $item->variant->product->name }} · {{ $item->variant->size }} ({{ $item->quantity }} pcs)</td>
                                    <td>{{ $item->order->business->name }}</td>
                                    <td>
                                        @if ($latest)
                                            <span class="status status-published">v{{ $latest->version }}</span>
                                            <span class="muted">{{ $latest->original_name }}</span>
                                        @else
                                            <span class="status">None yet</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="wb-toolbar">
                                            <a class="button button-secondary" href="{{ route('order-items.artwork.index', [$item->order, $item]) }}">Versions</a>
                                            @can('reviewArtwork', $item->order)
                                                <a class="button button-secondary" href="{{ route('order-items.preflight.show', [$item->order, $item]) }}">Preflight</a>
                                            @endcan
                                            @can('commentOnFeedback', $item->order)
                                                <a class="button button-secondary" href="{{ route('order-items.feedback.index', [$item->order, $item]) }}">Feedback</a>
                                            @endcan
                                            <a class="button button-secondary" href="{{ route('order-items.proof.show', [$item->order, $item]) }}">Proof</a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($projects->isNotEmpty())
            <section class="panel stack">
                <h2>Design project snapshots</h2>
                <div class="cards">
                    @foreach ($projects as $project)
                        <article class="panel stack">
                            <div>
                                <p class="eyebrow">{{ $project->variant ? $project->variant->product->name : 'Custom design' }}</p>
                                <h3>{{ $project->title }}</h3>
                                <p class="muted">{{ $project->artworkVersions->count() }} saved version(s)</p>
                            </div>
                            <div class="wb-toolbar">
                                <a class="button button-secondary" href="{{ route('designs.artwork.index', $project) }}">Version history</a>
                                <a class="card-link" href="{{ route('designs.show', $project) }}">Whiteboard →</a>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endif

<section class="panel stack" style="margin-top: 1.5rem;">
    <h2>Private design asset library</h2>
    <p class="muted">Upload logos or artwork files (PNG, JPG, SVG, PDF up to 10 MB) to reuse across your designs and extract color palettes.</p>

    <form class="stack" method="post" enctype="multipart/form-data" action="{{ $scopeProject ? route('designs.assets.store', $scopeProject) : route('assets.store') }}">
        @csrf
        <div class="form-grid">
            <label>Upload asset file
                <input type="file" name="file" accept=".png,.jpg,.jpeg,.svg,.pdf,image/png,image/jpeg,image/svg+xml,application/pdf" required>
            </label>
            @if (!$scopeProject && $projects->isNotEmpty())
                <label>Link to design project (optional)
                    <select name="design_project_id">
                        <option value="">Personal asset library</option>
                        @foreach ($projects as $project)
                            <option value="{{ $project->id }}">{{ $project->title }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
        </div>
        <div><button class="button">Upload asset</button></div>
    </form>

    @if ($assets->isEmpty())
        <p class="muted">No uploaded assets yet.</p>
    @else
        <div class="cards">
            @foreach ($assets as $asset)
                <article class="panel stack">
                    <div class="asset-card-head">
                        @if ($asset->isRaster())
                            <img class="artwork-thumb" src="{{ route('assets.download', ['asset' => $asset, 'inline' => 1]) }}" alt="{{ $asset->original_name }}">
                        @else
                            <span class="status">{{ $asset->extensionLabel() }}</span>
                        @endif
                        <div>
                            <strong>{{ $asset->original_name }}</strong>
                            <div class="muted">{{ $asset->mime_type }} · {{ number_format($asset->file_size / 1024, 1) }} KB</div>
                            @if ($asset->project)
                                <div class="muted">Project: {{ $asset->project->title }}</div>
                            @endif
                        </div>
                    </div>
                    <div class="wb-toolbar">
                        <a class="button button-secondary" href="{{ route('assets.download', $asset) }}">Download</a>
                        @if ($asset->isRaster())
                            <form method="post" action="{{ route('palettes.extract') }}">
                                @csrf
                                <input type="hidden" name="design_asset_id" value="{{ $asset->id }}">
                                @if ($scopeProject)
                                    <input type="hidden" name="design_project_id" value="{{ $scopeProject->id }}">
                                @endif
                                <button class="button button-secondary">Extract palette</button>
                            </form>
                        @endif
                        <form method="post" action="{{ route('assets.destroy', $asset) }}">
                            @csrf
                            @method('delete')
                            <button class="text-button">Remove</button>
                        </form>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>
@endsection
