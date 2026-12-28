<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class FulfillmentInvoicePolicy
{
    public function access(User $user): bool
    {
        return $user->hasRole(User::ROLE_CUSTOMER)
            || ($user->managed_business_id && $user->hasRole(
                User::ROLE_BUSINESS_ADMIN, User::ROLE_QUALITY_FULFILLMENT, User::ROLE_FINANCE_STAFF
            ));
    }

    public function handover(User $user, Order $order): bool
    {
        return $user->belongsToBusiness($order->printing_business_id)
            && $user->hasRole(User::ROLE_QUALITY_FULFILLMENT, User::ROLE_BUSINESS_ADMIN);
    }

    public function bill(User $user, Order $order): bool
    {
        return $user->belongsToBusiness($order->printing_business_id)
            && $user->hasRole(User::ROLE_FINANCE_STAFF, User::ROLE_BUSINESS_ADMIN);
    }

    public function viewHandover(User $user, Order $order): bool
    {
        return $this->handover($user, $order) || $this->ownsOrder($user, $order);
    }

    public function viewInvoice(User $user, Order $order): bool
    {
        return $this->bill($user, $order) || $this->ownsOrder($user, $order);
    }

    private function ownsOrder(User $user, Order $order): bool
    {
        return $user->hasRole(User::ROLE_CUSTOMER) && $order->user_id === $user->id;
    }
}
