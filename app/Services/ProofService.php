<?php

namespace App\Services;

use App\Models\ArtworkCheck;
use App\Models\ArtworkVersion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProofApproval;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProofService
{
    public function send(OrderItem $item, ArtworkVersion $version, User $staff, ?string $notes, bool $review): ProofApproval
    {
        return DB::transaction(function () use ($item, $version, $staff, $notes, $review) {
            $order = Order::lockForUpdate()->findOrFail($item->order_id);
            $this->ensureOpen($order);
            $version = $this->lockLatest($item, $version, 'proof');
            $proof = $version->proofForOrderItem($item);
            if ($proof && ! $proof->isInvalidated()) {
                throw ValidationException::withMessages(['proof' => 'This version already has a proof. Upload a revision to send another.']);
            }

            $check = $version->latestCheck;
            if ($review && ! $check) {
                $findings = ArtworkCheck::inspectVersion($version, $item);
                $result = ArtworkCheck::resolveOverallResult(null, $findings);
                $check = ArtworkCheck::recordForVersion($version, $staff, $result, $findings);
            }
            if (! $check?->isPassing()) {
                throw ValidationException::withMessages(['proof' => 'Review and pass the artwork checks before sending a proof.']);
            }

            $item->proofApprovals()->whereNull('invalidated_at')->update(['invalidated_at' => now()]);

            return ProofApproval::updateOrCreate(
                ['artwork_version_id' => $version->id, 'order_item_id' => $item->id],
                [
                    'user_id' => null, 'sent_by_user_id' => $staff->id,
                    'decision' => ProofApproval::DECISION_PENDING, 'proof_notes' => $notes,
                    'customer_notes' => null, 'sent_at' => now(), 'approved_at' => null, 'invalidated_at' => null,
                ]
            );
        }, 3);
    }

    public function decide(OrderItem $item, ArtworkVersion $version, User $customer, string $decision, ?string $notes): ProofApproval
    {
        return DB::transaction(function () use ($item, $version, $customer, $decision, $notes) {
            // Serialize decisions for different items before checking the whole order.
            $order = Order::lockForUpdate()->findOrFail($item->order_id);
            $this->ensureOpen($order);
            $version = $this->lockLatest($item, $version, 'decision');
            $proof = $version->proofForOrderItem($item);
            if (! $proof?->isPending() || ! $version->hasPassedPreflight()) {
                throw ValidationException::withMessages(['decision' => 'Only a pending proof with passing checks can be decided.']);
            }

            if ($decision === ProofApproval::DECISION_REJECTED) {
                return $proof->reject($customer, $notes);
            }

            $proof->approve($customer, $notes);
            if ($order->isReadyForProduction()) {
                $order->update(['status' => Order::STATUS_IN_PRODUCTION]);
            }

            return $proof;
        }, 3);
    }

    private function lockLatest(OrderItem $item, ArtworkVersion $version, string $field): ArtworkVersion
    {
        OrderItem::lockForUpdate()->findOrFail($item->id);
        $latest = $item->artworkVersions()->lockForUpdate()->first();
        if (! $latest || ! $latest->is($version)) {
            throw ValidationException::withMessages([$field => 'The artwork changed. Review the latest version.']);
        }

        return $latest;
    }

    private function ensureOpen(Order $order): void
    {
        if (in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_COMPLETED], true)) {
            throw ValidationException::withMessages(['order' => 'This order is closed.']);
        }
    }
}
