<?php

namespace App\Policies;

use App\Models\DesignAsset;
use App\Models\User;

class DesignAssetPolicy
{
    public function view(User $user, DesignAsset $asset): bool
    {
        return app(ArtworkPolicy::class)->viewAsset($user, $asset);
    }

    public function download(User $user, DesignAsset $asset): bool
    {
        return $this->view($user, $asset);
    }

    public function delete(User $user, DesignAsset $asset): bool
    {
        return app(ArtworkPolicy::class)->deleteAsset($user, $asset);
    }
}
