<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreArtworkCheckRequest;
use App\Models\ArtworkCheck;
use App\Models\ArtworkVersion;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ArtworkCheckController
{
    public function show(Request $request, Order $order, OrderItem $orderItem): View
    {
        abort_if($orderItem->order_id !== $order->id, 404);
        Gate::authorize('reviewArtwork', $order);

        $orderItem->load([
            'order.business',
            'order.customer',
            'variant.product',
            'artworkVersions.uploader',
            'artworkVersions.checks.reviewer',
            'artworkVersions.project.elements',
            'artworkVersions.proofApprovals',
        ]);

        $versions = $orderItem->artworkVersions;
        $requestedVersionId = $request->integer('version_id');
        $selectedVersion = $requestedVersionId > 0
            ? $versions->firstWhere('id', $requestedVersionId)
            : $versions->first();

        if ($selectedVersion === null) {
            $selectedVersion = $versions->first();
        }

        $autoFindings = $selectedVersion !== null
            ? ArtworkCheck::inspectVersion($selectedVersion, $orderItem)
            : [];

        return view('preflight.review', [
            'order' => $order,
            'orderItem' => $orderItem,
            'versions' => $versions,
            'selectedVersion' => $selectedVersion,
            'autoFindings' => $autoFindings,
            'checkLabels' => ArtworkCheck::CHECK_LABELS,
            'checkStatuses' => ArtworkCheck::CHECK_STATUSES,
            'results' => ArtworkCheck::RESULTS,
            'printableDimensions' => $orderItem->printableDimensionsMm(),
        ]);
    }

    public function store(
        StoreArtworkCheckRequest $request,
        Order $order,
        OrderItem $orderItem,
        ArtworkVersion $version,
    ): RedirectResponse|JsonResponse {
        abort_if($orderItem->order_id !== $order->id || $version->order_item_id !== $orderItem->id, 404);
        Gate::authorize('reviewArtwork', $order);

        $check = DB::transaction(function () use ($request, $version, $orderItem): ArtworkCheck {
            $locked = ArtworkVersion::lockForUpdate()->findOrFail($version->id);
            $autoFindings = ArtworkCheck::inspectVersion($locked, $orderItem);
            $submittedChecks = (array) $request->input('checks', []);
            $findings = [];

            foreach ($autoFindings as $key => $default) {
                if ($key === ArtworkCheck::CHECK_PRINTABLE_AREA && $locked->savedMockupPlacementFits() === false) {
                    $findings[$key] = $default;
                    continue;
                }

                $submitted = $submittedChecks[$key] ?? [];
                $message = trim((string) ($submitted['message'] ?? ''));

                $findings[$key] = [
                    'status' => $submitted['status'] ?? $default['status'],
                    'message' => $message !== '' ? $message : $default['message'],
                ];
            }

            return ArtworkCheck::recordForVersion(
                version: $locked,
                reviewer: $request->user(),
                result: (string) ($request->input('result') ?? ''),
                findings: $findings,
                notes: $request->filled('notes') ? trim((string) $request->input('notes')) : null,
            );
        }, 3);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Preflight check recorded as '.$check->result.'.',
                'check' => [
                    'id' => $check->id,
                    'artwork_version_id' => $check->artwork_version_id,
                    'result' => $check->result,
                    'findings' => $check->findings,
                    'notes' => $check->notes,
                    'is_passing' => $check->isPassing(),
                    'created_at' => $check->created_at?->toIso8601String(),
                ],
            ], 201);
        }

        return to_route('order-items.preflight.show', [$order, $orderItem, 'version_id' => $version->id])
            ->with('success', 'Recorded preflight check for v'.$version->version.' ('.$check->result.').');
    }
}
