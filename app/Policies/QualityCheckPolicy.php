<?php

namespace App\Policies;

use App\Models\ProductionJob;
use App\Models\QualityCheck;
use App\Models\User;

class QualityCheckPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->managed_business_id !== null
            && $user->hasRole(
                User::ROLE_QUALITY_FULFILLMENT,
                User::ROLE_PRODUCTION_STAFF,
                User::ROLE_BUSINESS_ADMIN,
            );
    }

    public function inspect(User $user, ProductionJob $job): bool
    {
        return $user->belongsToBusiness($job->printing_business_id)
            && $user->hasRole(User::ROLE_QUALITY_FULFILLMENT, User::ROLE_BUSINESS_ADMIN);
    }

    public function waive(User $user, QualityCheck $check): bool
    {
        $check->loadMissing('productionJob');
        $job = $check->productionJob;

        return $job !== null
            && $user->belongsToBusiness($job->printing_business_id)
            && $user->hasRole(User::ROLE_BUSINESS_ADMIN);
    }
}
