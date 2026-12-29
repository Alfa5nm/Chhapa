<?php

namespace App\Policies;

use App\Models\ArtworkVersion;
use App\Models\DesignAsset;
use App\Models\DesignProject;
use App\Models\OrderItem;
use App\Models\User;

class ArtworkPolicy
{
    public function view(User $user, ArtworkVersion $version): bool
    {
        $version->loadMissing(['orderItem.order', 'project']);

        if ($version->orderItem !== null && $version->orderItem->order !== null) {
            $order = $version->orderItem->order;
            if ($user->id === $order->user_id || $user->belongsToBusiness($order->printing_business_id)) {
                return true;
            }
        }

        if ($version->project !== null && $user->id === $version->project->user_id) {
            return true;
        }

        return $version->user_id !== null
            && $version->order_item_id === null
            && $version->design_project_id === null
            && $user->id === $version->user_id;
    }

    public function viewMockup(User $user, ArtworkVersion $version): bool
    {
        if (!$this->view($user, $version)) {
            return false;
        }

        $order = $version->orderItem?->order;

        return $version->order_item_id === null || ($order !== null
            && ($user->id === $order->user_id || $user->belongsToBusiness($order->printing_business_id)));
    }

    public function configureMockup(User $user, ArtworkVersion $version): bool
    {
        if (!$this->viewMockup($user, $version)) {
            return false;
        }

        if ($version->order_item_id === null) {
            return $version->project?->user_id === $user->id
                && ($user->hasRole(User::ROLE_CUSTOMER) || $user->hasRole(User::ROLE_DESIGNER_PREPRESS));
        }

        return $user->hasRole(User::ROLE_CUSTOMER)
            && $version->orderItem?->order?->user_id === $user->id;
    }

    public function download(User $user, ArtworkVersion $version): bool
    {
        return $this->view($user, $version);
    }

    public function uploadForProject(User $user, DesignProject $project): bool
    {
        return $user->id === $project->user_id;
    }

    public function uploadForOrderItem(User $user, OrderItem $orderItem): bool
    {
        $orderItem->loadMissing('order');
        $order = $orderItem->order;
        if ($order === null) {
            return false;
        }

        if ($user->id === $order->user_id) {
            return true;
        }

        return $user->belongsToBusiness($order->printing_business_id)
            && $user->hasRole(User::ROLE_BUSINESS_ADMIN, User::ROLE_DESIGNER_PREPRESS);
    }

    public function viewAsset(User $user, DesignAsset $asset): bool
    {
        if ($user->id === $asset->user_id) {
            return true;
        }

        $asset->loadMissing('project');
        if ($asset->project !== null && $user->id === $asset->project->user_id) {
            return true;
        }

        return $asset->artworkVersions()
            ->whereHas('orderItem.order', function ($query) use ($user): void {
                $query->where('user_id', $user->id);
                if ($user->managed_business_id !== null) {
                    $query->orWhere('printing_business_id', $user->managed_business_id);
                }
            })
            ->exists();
    }

    public function deleteAsset(User $user, DesignAsset $asset): bool
    {
        return $user->id === $asset->user_id;
    }
}
