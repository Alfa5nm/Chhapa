<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->id === $order->user_id
            || $user->belongsToBusiness($order->printing_business_id);
    }

    public function reviewArtwork(User $user, Order $order): bool
    {
        return $user->belongsToBusiness($order->printing_business_id)
            && $user->hasRole(User::ROLE_BUSINESS_ADMIN, User::ROLE_DESIGNER_PREPRESS);
    }

    public function commentOnFeedback(User $user, Order $order): bool
    {
        return $user->id === $order->user_id || $this->reviewArtwork($user, $order);
    }

    public function approveProof(User $user, Order $order): bool
    {
        return $user->id === $order->user_id;
    }
}
