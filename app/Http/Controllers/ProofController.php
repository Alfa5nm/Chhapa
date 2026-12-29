<?php

namespace App\Http\Controllers;

use App\Http\Requests\DecideProofRequest;
use App\Http\Requests\SendProofRequest;
use App\Models\ArtworkVersion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProofApproval;
use App\Notifications\PrepressActivityNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProofController
{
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

        if (!$version->isLatestForOrderItem()) {
            throw ValidationException::withMessages([
                'proof' => 'Only the latest artwork version can be sent for customer proof approval.',
            ]);
        }

        if ($version->hasFailedPreflight()) {
            throw ValidationException::withMessages([
                'proof' => 'Preflight check failed for v'.$version->version.'. Fix findings and pass preflight before sending a proof.',
            ]);
        }

        if (!$version->hasPassedPreflight()) {
            throw ValidationException::withMessages([
                'proof' => 'Run and pass preflight checks for v'.$version->version.' before sending a proof.',
            ]);
        }

        $notes = $request->filled('proof_notes') ? trim((string) $request->validated('proof_notes')) : null;

        $proof = DB::transaction(function () use ($version, $orderItem, $request, $notes): ProofApproval {
            ProofApproval::where('order_item_id', $orderItem->id)
                ->where('artwork_version_id', '!=', $version->id)
                ->whereNull('invalidated_at')
                ->update(['invalidated_at' => now()]);

            return ProofApproval::updateOrCreate(
                [
                    'artwork_version_id' => $version->id,
                    'order_item_id' => $orderItem->id,
                ],
                [
                    'user_id' => null,
                    'sent_by_user_id' => $request->user()->id,
                    'decision' => ProofApproval::DECISION_PENDING,
                    'proof_notes' => $notes,
                    'customer_notes' => null,
                    'sent_at' => now(),
                    'approved_at' => null,
                    'invalidated_at' => null,
                ]
            );
        }, 3);

        PrepressActivityNotification::dispatchForOrderItem(
            $orderItem,
            $request->user(),
            'proof_sent',
            sprintf('Proof ready for review on Order #%d (v%d)', $order->id, $version->version),
            sprintf('%s sent Artwork v%d proof for your approval%s', $request->user()->name, $version->version, $notes !== null ? ': '.$notes : '.'),
            route('order-items.proof.show', [$order, $orderItem], false),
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

        return to_route('order-items.proof.show', [$order, $orderItem])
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

        $proof = ProofApproval::where('artwork_version_id', $version->id)
            ->where('order_item_id', $orderItem->id)
            ->first();

        if ($proof === null) {
            throw ValidationException::withMessages([
                'decision' => 'No proof has been sent for Artwork Version v'.$version->version.' yet.',
            ]);
        }

        if ($proof->isInvalidated() || !$version->isLatestForOrderItem()) {
            throw ValidationException::withMessages([
                'decision' => 'Artwork Version v'.$version->version.' has been superseded by a newer upload and cannot be approved.',
            ]);
        }

        if ($version->hasFailedPreflight() || !$version->hasPassedPreflight()) {
            throw ValidationException::withMessages([
                'decision' => 'Artwork Version v'.$version->version.' has not passed preflight checks.',
            ]);
        }

        $decision = (string) $request->validated('decision');
        $notes = $request->filled('customer_notes') ? trim((string) $request->validated('customer_notes')) : null;
        $user = $request->user();

        if ($decision === ProofApproval::DECISION_APPROVED) {
            $proof->approve($user, $notes);
            $notice = 'Approved proof for Artwork Version v'.$version->version.'.';
        } else {
            $proof->reject($user, $notes);
            $notice = 'Requested changes on Artwork Version v'.$version->version.'. Please revise your design and upload a new version.';
        }

        PrepressActivityNotification::dispatchForOrderItem(
            $orderItem,
            $user,
            $decision === ProofApproval::DECISION_APPROVED ? 'proof_approved' : 'proof_rejected',
            sprintf(
                'Proof %s on Order #%d (v%d)',
                $decision === ProofApproval::DECISION_APPROVED ? 'approved' : 'rejected',
                $order->id,
                $version->version
            ),
            sprintf(
                '%s %s Artwork v%d proof%s',
                $user->name,
                $decision === ProofApproval::DECISION_APPROVED ? 'approved' : 'requested changes on',
                $version->version,
                $notes !== null ? ' — '.$notes : '.'
            ),
            route('order-items.proof.show', [$order, $orderItem], false),
            $decision,
        );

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

        return to_route('order-items.proof.show', [$order, $orderItem])->with('success', $notice);
    }

    public function release(Request $request, Order $order, OrderItem $orderItem): RedirectResponse|JsonResponse
    {
        abort_if($orderItem->order_id !== $order->id, 404);
        Gate::authorize('reviewArtwork', $order);

        $latest = $orderItem->latestArtworkVersion()->first();
        if ($latest === null) {
            throw ValidationException::withMessages([
                'release' => 'Production release blocked: no artwork version has been uploaded for this order item.',
            ]);
        }

        if ($latest->hasFailedPreflight()) {
            throw ValidationException::withMessages([
                'release' => 'Production release blocked: preflight check failed for Artwork Version v'.$latest->version.'.',
            ]);
        }

        if (!$latest->hasPassedPreflight()) {
            throw ValidationException::withMessages([
                'release' => 'Production release blocked: preflight check has not passed for Artwork Version v'.$latest->version.'.',
            ]);
        }

        if (!$orderItem->hasApprovedLatestArtwork()) {
            throw ValidationException::withMessages([
                'release' => 'Production release blocked: latest Artwork Version v'.$latest->version.' requires an active customer proof approval.',
            ]);
        }

        if (!$order->isReadyForProduction()) {
            throw ValidationException::withMessages([
                'release' => 'Production release blocked: every item in this order must have an approved latest artwork version.',
            ]);
        }

        $order->update(['status' => Order::STATUS_IN_PRODUCTION]);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Order #'.$order->id.' released to production.',
                'status' => $order->status,
            ]);
        }

        return to_route('order-items.proof.show', [$order, $orderItem])
            ->with('success', 'Order #'.$order->id.' released to production for Artwork Version v'.$latest->version.'.');
    }
}
