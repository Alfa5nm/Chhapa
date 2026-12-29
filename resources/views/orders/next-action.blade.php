@php
    $version = $step['version'];
    $action = $step['action'];
@endphp
@if ($order->status !== App\Models\Order::STATUS_CANCELLED)
    <div class="order-action stack">
        @if ($version && in_array($action, ['review', 'revise', 'decide']))
            <div class="wb-toolbar">
                @if ($version->isRasterPreviewable())
                    <img class="order-preview" alt="Artwork v{{ $version->version }}"
                         src="{{ route('artwork-versions.download', ['version' => $version, 'inline' => 1]) }}">
                @endif
                <a href="{{ route('mockups.show', $version) }}">Preview artwork v{{ $version->version }}</a>
                <a href="{{ route('artwork-versions.download', $version) }}">Download file</a>
            </div>
        @endif

        @if (in_array($action, ['upload', 'revise']))
            <strong>{{ $version ? 'Artwork needs revision' : 'Add artwork for this item' }}</strong>
            @if ($step['proof']?->customer_notes)
                <p>{{ $step['proof']->customer_notes }}</p>
            @endif
            @can('uploadForOrderItem', [App\Models\ArtworkVersion::class, $item])
                <form method="post" enctype="multipart/form-data" action="{{ route('order-items.artwork.store', [$order, $item]) }}" class="wb-toolbar">
                    @csrf
                    <input type="hidden" name="from_order" value="1">
                    <label>Artwork file <input type="file" name="file" required></label>
                    <button class="button">{{ $version ? 'Upload revision' : 'Upload artwork' }}</button>
                </form>
            @endcan
        @endif

        @if ($version && in_array($action, ['review', 'revise']))
            <details @if (auth()->user()->can('reviewArtwork', $order) || $action === 'revise') open @endif>
                <summary>{{ $step['check'] ? 'Recorded checks' : 'Automatic artwork checks' }}</summary>
                @foreach ($step['findings'] as $key => $finding)
                    <p><strong>{{ App\Models\ArtworkCheck::CHECK_LABELS[$key] ?? $key }} · {{ ucfirst($finding['status']) }}</strong>
                        {{ $finding['message'] ?? '' }}</p>
                @endforeach
            </details>
            @can('reviewArtwork', $order)
                @if ($action === 'review')
                    <form method="post" action="{{ route('order-items.proof.send', [$order, $item, $version]) }}" class="stack">
                        @csrf
                        <input type="hidden" name="from_order" value="1">
                        <input type="hidden" name="review" value="1">
                        <label>Note for the customer (optional)<input name="proof_notes" maxlength="1000"></label>
                        <div><button class="button">{{ $step['check'] ? 'Send proof' : 'Review & send proof' }}</button></div>
                    </form>
                @endif
                <a href="{{ route('order-items.preflight.show', [$order, $item]) }}">Review individual checks</a>
            @else
                @if ($action === 'review')
                    <p>Waiting for the print shop to review the artwork and send a proof.</p>
                @endif
            @endcan
        @elseif ($action === 'decide')
            @can('approveProof', $order)
                <strong>Check the artwork and placement before approving v{{ $version->version }}.</strong>
                @if ($step['proof']->proof_notes)
                    <p>{{ $step['proof']->proof_notes }}</p>
                @endif
                <form method="post" action="{{ route('order-items.proof.decide', [$order, $item, $version]) }}" class="stack">
                    @csrf
                    <input type="hidden" name="from_order" value="1">
                    <label>Note for the printer (optional)<input name="customer_notes" maxlength="1000"></label>
                    <div class="wb-toolbar">
                        <button class="button" name="decision" value="approved">Approve proof v{{ $version->version }}</button>
                        <button class="button button-secondary" name="decision" value="rejected">Request changes</button>
                    </div>
                </form>
            @else
                <p>Waiting for the customer to approve v{{ $version->version }}.</p>
            @endcan
        @elseif ($action === 'quality')
            <strong>Printing complete. Quality inspection is next.</strong>
            @can('viewAny', App\Models\QualityCheck::class)
                <a href="{{ route('quality.index') }}">Open quality checks</a>
            @endcan
        @elseif ($action === 'delivery')
            <strong>{{ $item->fulfillmentLines->sum('quantity') }} of {{ $item->quantity }} units handed over.</strong>
        @elseif (in_array($action, ['schedule', 'produce']))
            @if (in_array($progress['stage'], ['review', 'proof']))
                <p>Approved. Waiting for the other items.</p>
            @else
                <p>{{ $action === 'schedule' ? 'Ready for scheduling.' : 'Production job assigned.' }}</p>
                @can('viewAny', App\Models\ProductionJob::class)
                    <a href="{{ $action === 'schedule' ? route('scheduling.index', ['item' => $item->id]) : route('production.index') }}">
                        {{ $action === 'schedule' ? 'Schedule job' : 'Open production' }}
                    </a>
                @endcan
            @endif
        @endif
    </div>
@endif
