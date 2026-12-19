<?php

namespace App\Policies;

use App\Models\Machine;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkflowTemplate;

class EquipmentPolicy
{
    public function manage(User $user, Machine|Product|WorkflowTemplate|null $item = null): bool
    {
        return $user->managed_business_id !== null
            && $user->hasRole(User::ROLE_PRODUCTION_STAFF, User::ROLE_BUSINESS_ADMIN)
            && (! $item || $user->belongsToBusiness($item->printing_business_id));
    }
}
