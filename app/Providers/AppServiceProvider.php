<?php

namespace App\Providers;

use App\Models\ArtworkVersion;
use App\Policies\ArtworkPolicy;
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
        Gate::policy(ArtworkVersion::class, ArtworkPolicy::class);
    }
}
