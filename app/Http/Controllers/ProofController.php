<?php

namespace App\Http\Controllers;

use App\Http\Requests\DecideProofRequest;
use App\Http\Requests\SendProofRequest;
use App\Models\ArtworkVersion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProofApproval;
use App\Services\ProofService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProofController
{
    public function __construct(private ProofService $proofs) {}

    public function show(Request $request, Order $order, OrderItem $orderItem): View
    {
        abort_if($orderItem->order_id !== $order->id, 404);
        Gate::authorize('view', $order);

        $orderItem->load([
            'order.business',
            'order.customer',
            'variant.product',
            'artworkVersions.uploader',
            'artworkVersions.checks.reviewer',
            'artworkVersions.proofApprovals.customer',
            'artworkVersions.proofApprovals.sender',
            'artworkVersions.feedbackThreads.comments.author',
            'artworkVersions.project',
        ]);

        $versions = $orderItem->artworkVersions;
        $latestVersion = $versions->first();

        return view('proofs.show', [
            'order' => $order,
            'orderItem' => $orderItem,
            'versions' => $versions,
            'latestVersion' => $latestVersion,
            'hasApprovedLatest' => $orderItem->hasApprovedLatestArtwork(),
            'canReview' => Gate::allows('reviewArtwork', $order),
            'canApprove' => Gate::allows('approveProof', $order),
        ]);
    }

    public function send(
        SendProofRequest $request,
        Order $order,
        OrderItem $orderItem,
        ArtworkVersion $version,
    ): RedirectResponse|JsonResponse {
        abort_if($orderItem->order_id !== $order->id || $version->order_item_id !== $orderItem->id, 404);
        Gate::authorize('reviewArtwork', $order);

        $proof = $this->proofs->send(
            $orderItem, $version, $request->user(), $request->validated('proof_notes'), $request->boolean('review')
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Proof sent for Artwork Version v'.$version->version.'.',
                'proof' => [
                    'id' => $proof->id,
                    'artwork_version_id' => $proof->artwork_version_id,
                    'order_item_id' => $proof->order_item_id,
                    'decision' => $proof->decision,
                    'sent_at' => $proof->sent_at?->toIso8601String(),
                ],
            ], 201);
        }

        return $this->reviewPage($request, $order, $orderItem)
            ->with('success', 'Sent proof for Artwork Version v'.$version->version.' to customer.');
    }

    public function decide(
        DecideProofRequest $request,
        Order $order,
        OrderItem $orderItem,
        ArtworkVersion $version,
    ): RedirectResponse|JsonResponse {
        abort_if($orderItem->order_id !== $order->id || $version->order_item_id !== $orderItem->id, 404);
        Gate::authorize('approveProof', $order);

        $decision = $request->validated('decision');
        $proof = $this->proofs->decide(
            $orderItem, $version, $request->user(), $decision, $request->validated('customer_notes')
        );
        $notice = $decision === ProofApproval::DECISION_APPROVED
            ? 'Approved proof for Artwork Version v'.$version->version.'.'
            : 'Changes requested. Upload a revised version for review.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $notice,
                'proof' => [
                    'id' => $proof->id,
                    'artwork_version_id' => $proof->artwork_version_id,
                    'decision' => $proof->decision,
                    'approved_at' => $proof->approved_at?->toIso8601String(),
                ],
                'has_approved_latest' => $orderItem->hasApprovedLatestArtwork(),
            ]);
        }

        return $this->reviewPage($request, $order, $orderItem)->with('success', $notice);
    }

    private function reviewPage(Request $request, Order $order, OrderItem $item): RedirectResponse
    {
        return $request->boolean('from_order')
            ? to_route('orders.show', $order)
            : to_route('order-items.proof.show', [$order, $item]);
    }

    public function release(Request $request, Order $order, OrderItem $orderItem): RedirectResponse|JsonResponse
    {
        abort_if($orderItem->order_id !== $order->id, 404);
        Gate::authorize('reviewArtwork', $order);

        // Retain the original endpoint for clients that still request release explicitly.
        if (! $order->isReadyForProduction()) {
            throw ValidationException::withMessages([
                'release' => 'Every item in an open order requires passing checks and an approved latest proof.',
            ]);
        }
        $order->update(['status' => Order::STATUS_IN_PRODUCTION]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Order #'.$order->id.' released to production.',
                'status' => $order->status,
            ]);
        }

        return $this->reviewPage($request, $order, $orderItem)
            ->with('success', 'Order #'.$order->id.' released to production.');
    }
}
