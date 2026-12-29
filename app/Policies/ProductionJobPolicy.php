<?php

namespace App\Policies;

use App\Models\ProductionJob;
use App\Models\User;

class ProductionJobPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->managed_business_id !== null
            && $user->hasRole(User::ROLE_PRODUCTION_STAFF, User::ROLE_BUSINESS_ADMIN);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, ProductionJob $job): bool
    {
        return $user->belongsToBusiness($job->printing_business_id)
            && $user->hasRole(User::ROLE_PRODUCTION_STAFF, User::ROLE_BUSINESS_ADMIN);
    }

    public function update(User $user, ProductionJob $job): bool
    {
        return $this->view($user, $job);
    }

    public function cancel(User $user, ProductionJob $job): bool
    {
        return $this->view($user, $job);
    }

    public function recordProgress(User $user, ProductionJob $job): bool
    {
        return $this->view($user, $job);
    }

    public function consumeMaterials(User $user, ProductionJob $job): bool
    {
        return $user->belongsToBusiness($job->printing_business_id)
            && $user->hasRole(
                User::ROLE_PRODUCTION_STAFF,
                User::ROLE_INVENTORY_STAFF,
                User::ROLE_BUSINESS_ADMIN,
            );
    }
}
