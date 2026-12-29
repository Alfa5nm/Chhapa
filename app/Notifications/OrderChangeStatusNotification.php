<?php

namespace App\Notifications;

use App\Models\OrderChange;
use App\Models\User;
use Illuminate\Notifications\Notification;

class OrderChangeStatusNotification extends Notification
{
    public function __construct(
        public readonly OrderChange $orderChange,
        public readonly string $event,
        public readonly User $actor,
    ) {
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $this->orderChange->loadMissing('order.business', 'orderItem.variant.product');
        $order = $this->orderChange->order;
        $reason = (string) ($this->orderChange->proposed_change['reason'] ?? '');
        $notes = (string) ($this->orderChange->decision_notes ?? '');
        $scope = $this->orderChange->orderItem
            ? $this->orderChange->orderItem->variant?->product?->name ?? 'Order item'
            : 'Order-wide';

        if ($this->event === 'submitted') {
            $title = sprintf('New change request #%d on Order #%d', $this->orderChange->id, $order->id);
            $message = sprintf(
                '%s requested a change (%s)%s',
                $this->actor->name,
                $scope,
                $reason !== '' ? ': '.$reason : '.'
            );
        } elseif ($this->event === OrderChange::DECISION_APPROVED) {
            $title = sprintf('Change request #%d approved (Order #%d)', $this->orderChange->id, $order->id);
            $message = sprintf(
                'Approved by %s (%s)%s',
                $this->actor->name,
                $scope,
                $notes !== '' ? ' — '.$notes : '.'
            );
        } else {
            $title = sprintf('Change request #%d rejected (Order #%d)', $this->orderChange->id, $order->id);
            $message = sprintf(
                'Rejected by %s (%s)%s',
                $this->actor->name,
                $scope,
                $notes !== '' ? ' — '.$notes : '.'
            );
        }

        return [
            'event' => $this->event,
            'decision' => $this->orderChange->decision,
            'order_id' => $order->id,
            'order_change_id' => $this->orderChange->id,
            'business_name' => $order->business?->name ?? 'Printing business',
            'actor_name' => $this->actor->name,
            'title' => $title,
            'message' => $message,
            'url' => route('orders.changes.index', $order, false),
        ];
    }
}
