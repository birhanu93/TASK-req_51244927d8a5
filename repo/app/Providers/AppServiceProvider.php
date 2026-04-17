<?php

namespace App\Providers;

use App\Models\Intent;
use App\Models\Project;
use App\Policies\IntentPolicy;
use App\Policies\ProjectPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\Observability\Metrics::class);
        $this->app->singleton(\App\Services\Observability\FeatureToggle::class);
        $this->app->singleton(\App\Services\Recommender\RecommenderService::class);
        $this->app->singleton(\App\Support\TenantContext::class);
    }

    public function boot(): void
    {
        Gate::policy(Project::class, ProjectPolicy::class);
        Gate::policy(Intent::class, IntentPolicy::class);

        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->symbols()->uncompromised(0));

        Gate::define('access-admin', fn ($user) => $user->isAdmin());
        Gate::define('triage-queue', fn ($user) => $user->isAdmin() || $user->isEditor() || $user->isAuthor());
    }
}
