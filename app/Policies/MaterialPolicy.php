<?php

namespace App\Policies;

use App\Models\Material;
use App\Models\User;

class MaterialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->managed_business_id !== null
            && $user->hasRole(
                User::ROLE_BUSINESS_ADMIN,
                User::ROLE_INVENTORY_STAFF,
                User::ROLE_PRODUCTION_STAFF,
            );
    }

    public function view(User $user, Material $material): bool
    {
        return $this->viewAny($user)
            && $user->belongsToBusiness($material->printing_business_id);
    }

    public function create(User $user): bool
    {
        return $user->managed_business_id !== null
            && $user->hasRole(User::ROLE_BUSINESS_ADMIN, User::ROLE_INVENTORY_STAFF);
    }

    public function recordMovement(User $user, Material $material): bool
    {
        return $this->create($user)
            && $user->belongsToBusiness($material->printing_business_id);
    }

    public function reserve(User $user, Material $material): bool
    {
        return $this->view($user, $material);
    }
}
