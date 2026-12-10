<?php

namespace App\Providers;

use App\Support\PreventionPortalAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (['ver', 'crear', 'editar', 'eliminar'] as $action) {
            Gate::define('prevencion-publicaciones.'.$action, fn ($user) => PreventionPortalAccess::allows($user, $action));
        }
        RateLimiter::for('prevention-likes', fn ($r) => [Limit::perMinute(30)->by($r->attributes->get('prevention_visitor_hash', $r->ip())), Limit::perMinute(500)->by($r->ip())]);
    }
}
