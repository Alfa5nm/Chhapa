@extends('layout')
@section('title', 'Preflight Review · Order #' . $order->id)
@section('content')
<a class="back" href="{{ route('order-items.artwork.index', [$order, $orderItem]) }}">← Back to artwork history</a>

<header class="page-heading">
    <div>
        <p class="eyebrow">Prepress Preflight Checking (F06) · {{ $order->business->name }}</p>
        <h1>Order #{{ $order->id }} · {{ $orderItem->variant->product->name }}</h1>
        <p class="muted">
            Variant: {{ $orderItem->variant->size }} · {{ $orderItem->variant->material }} · {{ $orderItem->variant->method }}
            · Printable area: {{ $orderItem->variant->printable_area }}
            @if ($printableDimensions)
                ({{ number_format($printableDimensions[0], 0) }} × {{ number_format($printableDimensions[1], 0) }} mm)
            @endif
        </p>
    </div>
</header>

<nav class="subnav-tabs" aria-label="Order item review workflow">
    <a class="button button-secondary" href="{{ route('order-items.artwork.index', [$order, $orderItem]) }}">Artwork history</a>
    <a class="button button-secondary active" href="{{ route('order-items.preflight.show', [$order, $orderItem]) }}">Preflight review</a>
    <a class="button button-secondary" href="{{ route('order-items.feedback.index', [$order, $orderItem]) }}">Design feedback</a>
    <a class="button button-secondary" href="{{ route('order-items.proof.show', [$order, $orderItem]) }}">Proof approval</a>
</nav>

@if ($errors->any())
    <section class="notice error" role="alert">
        <strong>Check the preflight submission</strong>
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
        <p class="muted">A customer or staff member must upload an artwork version before preflight checks can be recorded.</p>
        <div>
            <a class="button" href="{{ route('order-items.artwork.index', [$order, $orderItem]) }}">Open artwork upload</a>
        </div>
    </section>
@else
    <section class="panel stack" style="margin-bottom: 1.25rem;">
        <h2>Select artwork version to inspect</h2>
        <div class="wb-toolbar">
            @foreach ($versions as $version)
                @php
                    $latestCheck = $version->checks->first();
                    $isSelected = $selectedVersion && $selectedVersion->id === $version->id;
                @endphp
                <a class="button button-secondary {{ $isSelected ? 'active' : '' }}"
                    href="{{ route('order-items.preflight.show', [$order, $orderItem, 'version_id' => $version->id]) }}">
                    v{{ $version->version }}
                    @if ($loop->first)
                        (Latest)
                    @endif
                    @if ($latestCheck)
                        · {{ ucfirst($latestCheck->result) }}
                    @endif
                </a>
            @endforeach
        </div>
    </section>

    @if ($selectedVersion)
        <section class="panel stack" style="margin-bottom: 1.25rem;">
            <div class="wb-side-header">
                <div>
                    <p class="eyebrow">Inspecting Artwork Version v{{ $selectedVersion->version }}</p>
                    <h2>{{ $selectedVersion->original_name ?? 'snapshot.png' }}</h2>
                    <p class="muted">
                        MIME: {{ $selectedVersion->mime_type ?? 'image/png' }}
                        · Uploaded by {{ $selectedVersion->uploader?->name ?? 'System' }}
                        on {{ $selectedVersion->created_at?->format('Y-m-d H:i') }}
                    </p>
                </div>
                <div class="wb-toolbar">
                    <a class="button button-secondary" href="{{ route('artwork-versions.download', $selectedVersion) }}">Download file</a>
                    @if (\Illuminate\Support\Facades\Route::has('mockup.show'))
                        <a class="button button-secondary" href="{{ route('mockup.show', [$order, $orderItem]) }}">Open Mockup Viewer</a>
                    @endif
                </div>
            </div>

            @if ($selectedVersion->isRasterPreviewable())
                <div>
                    <img class="artwork-thumb" style="max-width: 16rem; max-height: 12rem;"
                        src="{{ route('artwork-versions.download', ['version' => $selectedVersion, 'inline' => 1]) }}"
                        alt="Artwork v{{ $selectedVersion->version }} preview">
                </div>
            @endif

            <form id="preflight-form" class="stack" method="post" action="{{ route('order-items.preflight.store', [$order, $orderItem, $selectedVersion]) }}">
                @csrf
                <h3>Preflight checklist (5 required checks)</h3>
                <p class="muted">Any check marked <strong>Fail</strong> stores findings and blocks sending proofs or releasing the order to production.</p>

                <div>
                    @foreach ($checkLabels as $key => $label)
                        @php
                            $finding = $autoFindings[$key] ?? ['status' => 'pass', 'message' => ''];
                            $oldStatus = old("checks.$key.status", $finding['status']);
                            $oldMessage = old("checks.$key.message", $finding['message']);
                        @endphp
                        <div class="check-row">
                            <div>
                                <strong>{{ $label }}</strong>
                            </div>
                            <label>Status
                                <select class="preflight-check-status" name="checks[{{ $key }}][status]">
                                    @foreach ($checkStatuses as $status)
                                        <option value="{{ $status }}" @selected($oldStatus === $status)>{{ ucfirst($status) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Findings / notes
                                <input name="checks[{{ $key }}][message]" maxlength="500" value="{{ $oldMessage }}">
                            </label>
                        </div>
                    @endforeach
                </div>

                @php
                    $defaultOverall = \App\Models\ArtworkCheck::resolveOverallResult(null, $autoFindings);
                @endphp
                <div class="form-grid">
                    <label>Overall preflight result
                        <select id="preflight-overall-result" name="result">
                            @foreach ($results as $result)
                                <option value="{{ $result }}" @selected(old('result', $defaultOverall) === $result)>{{ ucfirst($result) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Prepress reviewer notes (optional)
                        <input name="notes" maxlength="1000" value="{{ old('notes') }}" placeholder="e.g. Bleed verified for sublimation wrap">
                    </label>
                </div>

                <div class="wb-toolbar">
                    <button class="button">Record preflight check for v{{ $selectedVersion->version }}</button>
                    <a class="button button-secondary" href="{{ route('order-items.proof.show', [$order, $orderItem]) }}">Go to proof approval →</a>
                </div>
            </form>
        </section>

        <section class="panel stack">
            <h2>Preflight history for v{{ $selectedVersion->version }}</h2>
            @if ($selectedVersion->checks->isEmpty())
                <p class="muted">No preflight checks have been recorded for Artwork Version v{{ $selectedVersion->version }} yet.</p>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Recorded</th>
                                <th>Reviewer</th>
                                <th>Result</th>
                                <th>Findings</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($selectedVersion->checks as $check)
                                <tr>
                                    <td>{{ $check->created_at?->format('Y-m-d H:i') }}</td>
                                    <td>{{ $check->reviewer?->name ?? 'Staff' }}</td>
                                    <td><span class="status status-{{ $check->result }}">{{ ucfirst($check->result) }}</span></td>
                                    <td>
                                        @if (is_array($check->findings) && $check->findings !== [])
                                            <ul class="warning-list">
                                                @foreach ($check->findings as $key => $item)
                                                    <li>
                                                        <strong>{{ $checkLabels[$key] ?? ucfirst((string) $key) }}</strong>
                                                        ({{ $item['status'] ?? 'n/a' }}): {{ $item['message'] ?? '' }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>{{ $check->notes ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
@endif
@endsection
