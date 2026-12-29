<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class FinanceReportPolicy
{
    public function viewLedger(User $user): bool
    {
        return $user->hasRole(User::ROLE_CUSTOMER)
            || ($user->managed_business_id !== null && $user->hasRole(
                User::ROLE_FINANCE_STAFF,
                User::ROLE_BUSINESS_ADMIN,
            ));
    }

    public function recordPayment(User $user, Invoice $invoice): bool
    {
        return $user->belongsToBusiness((int) $invoice->printing_business_id)
            && $user->hasRole(User::ROLE_FINANCE_STAFF, User::ROLE_BUSINESS_ADMIN);
    }

    public function viewInvoicePayments(User $user, Invoice $invoice): bool
    {
        if ($this->recordPayment($user, $invoice)) {
            return true;
        }

        $invoice->loadMissing('order');

        return $user->hasRole(User::ROLE_CUSTOMER)
            && $invoice->order !== null
            && $invoice->order->user_id === $user->id;
    }

    public function viewReports(User $user): bool
    {
        return $user->managed_business_id !== null
            && $user->hasRole(User::ROLE_BUSINESS_ADMIN);
    }
}
