<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function create(User $user): bool
    {
        return $user->isBusinessAdmin();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->isBusinessAdmin() && $user->belongsToBusiness($product->printing_business_id);
    }
}
