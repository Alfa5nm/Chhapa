<?php

namespace App\Policies;

use App\Models\DesignProject;
use App\Models\User;

class DesignProjectPolicy
{
    public function view(User $user, DesignProject $design): bool
    {
        return $user->id === $design->user_id;
    }

    public function update(User $user, DesignProject $design): bool
    {
        return $user->id === $design->user_id;
    }

    public function delete(User $user, DesignProject $design): bool
    {
        return $user->id === $design->user_id;
    }
}
