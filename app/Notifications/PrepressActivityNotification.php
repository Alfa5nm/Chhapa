<?php

namespace App\Notifications;

use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;

class PrepressActivityNotification extends Notification
{
    public function __construct(
        public readonly OrderItem $orderItem,
        public readonly User $actor,
        public readonly string $event,
        public readonly string $title,
        public readonly string $message,
        public readonly string $url,
        public readonly string $decision = 'pending',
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
        $this->orderItem->loadMissing('order.business');
        $order = $this->orderItem->order;

        return [
            'event' => $this->event,
            'decision' => $this->decision,
            'order_id' => $order?->id,
            'order_item_id' => $this->orderItem->id,
            'business_name' => $order?->business?->name ?? 'Printing business',
            'actor_name' => $this->actor->name,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
        ];
    }

    public static function dispatchForOrderItem(
        OrderItem $orderItem,
        User $actor,
        string $event,
        string $title,
        string $message,
        string $url,
        string $decision = 'pending',
    ): void {
        $orderItem->loadMissing('order.customer', 'order.business');
        $order = $orderItem->order;
        if ($order === null) {
            return;
        }

        if ($actor->id === $order->user_id) {
            $recipients = User::where('managed_business_id', $order->printing_business_id)
                ->whereIn('role', [User::ROLE_DESIGNER_PREPRESS, User::ROLE_BUSINESS_ADMIN])
                ->get();
        } else {
            $recipients = collect([$order->customer])->filter();
        }

        $recipients = $recipients->unique('id')->values();
        if ($recipients->isNotEmpty()) {
            NotificationFacade::send(
                $recipients,
                new self($orderItem, $actor, $event, $title, $message, $url, $decision)
            );
        }
    }
}
