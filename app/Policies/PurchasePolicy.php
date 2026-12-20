<?php

namespace App\Policies;

use App\Models\MaterialRequirement;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;

class PurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->managed_business_id !== null
            && $user->hasRole(User::ROLE_BUSINESS_ADMIN, User::ROLE_INVENTORY_STAFF);
    }

    public function manage(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Supplier|PurchaseOrder|MaterialRequirement $record): bool
    {
        if (!$this->viewAny($user)) {
            return false;
        }

        if ($record instanceof MaterialRequirement) {
            $record->loadMissing(['variant.product', 'material']);

            return $record->material !== null
                && $record->variant?->product !== null
                && $user->belongsToBusiness($record->material->printing_business_id)
                && $user->belongsToBusiness($record->variant->product->printing_business_id);
        }

        return $user->belongsToBusiness($record->printing_business_id);
    }

    public function update(User $user, Supplier|PurchaseOrder|MaterialRequirement $record): bool
    {
        return $this->view($user, $record);
    }

    public function delete(User $user, Supplier|PurchaseOrder|MaterialRequirement $record): bool
    {
        return $this->view($user, $record);
    }

    public function receive(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $this->view($user, $purchaseOrder);
    }
}
