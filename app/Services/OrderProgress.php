<?php

namespace App\Services;

use App\Models\ArtworkCheck;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductionJob;

class OrderProgress
{
    public const STAGES = [
        'placed' => 'Order placed',
        'review' => 'Artwork review',
        'proof' => 'Customer approval',
        'production' => 'Production',
        'quality' => 'Quality check',
        'delivery' => 'Delivery & payment',
    ];

    public function forOrder(Order $order): array
    {
        $items = [];
        foreach ($order->items as $item) {
            $item->setRelation('order', $order);
            $items[$item->id] = $this->forItem($item);
        }

        // A mixed order shows the earliest unfinished stage.
        $stages = array_intersect(array_keys(self::STAGES), array_column($items, 'stage'));
        $stage = reset($stages) ?: 'placed';

        return [
            'steps' => self::STAGES,
            'stage' => $stage,
            'items' => $items,
            'settled' => $stage === 'delivery' && $order->invoice
                && $order->invoice->outstandingBalance() <= 0
                && $order->items->every(fn ($item) => $item->fulfillmentLines->sum('quantity') >= $item->quantity),
        ];
    }

    private function forItem(OrderItem $item): array
    {
        $version = $item->latestArtworkVersion;
        $check = $version?->latestCheck;
        $proof = $version?->proofApprovals->firstWhere('order_item_id', $item->id);
        $findings = [];
        $stage = 'review';
        $action = 'upload';

        if ($version) {
            $findings = $check?->findings ?? ArtworkCheck::inspectVersion($version, $item);
            $failed = $check ? $check->isFailed()
                : ArtworkCheck::resolveOverallResult(null, $findings) === ArtworkCheck::RESULT_FAILED;
            if ($failed || $proof?->isRejected() || $proof?->isInvalidated()) {
                $action = 'revise';
            } elseif ($proof?->isPending() && $check?->isPassing()) {
                $stage = 'proof';
                $action = 'decide';
            } elseif ($proof?->isApproved() && $check?->isPassing()) {
                $stage = 'production';
                $action = 'schedule';
                $jobs = $item->productionJobs->where('state', '!=', ProductionJob::STATE_CANCELLED);
                if ($item->acceptedProducedQuantity() >= $item->quantity) {
                    $stage = $action = 'delivery';
                } elseif ($jobs->isNotEmpty() && $jobs->every->isCompleted()) {
                    $stage = $action = 'quality';
                } elseif ($jobs->isNotEmpty()) {
                    $action = 'produce';
                }
            } else {
                $action = 'review';
            }
        }

        return compact('stage', 'action', 'version', 'check', 'proof', 'findings');
    }
}
