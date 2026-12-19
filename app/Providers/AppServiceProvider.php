<?php

namespace App\Providers;

use App\Models\ArtworkVersion;
use App\Models\FeedbackComment;
use App\Policies\ArtworkPolicy;
use App\Policies\FeedbackCommentPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::define('manage-equipment', [\App\Policies\EquipmentPolicy::class, 'manage']);
        Gate::policy(ArtworkVersion::class, ArtworkPolicy::class);
        Gate::policy(FeedbackComment::class, FeedbackCommentPolicy::class);
    }
}
