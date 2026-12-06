<?php

namespace App\Providers;

use App\Rules\NotExamplePassword;
use App\Rules\PasswordWithoutNorman;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Telescope\TelescopeServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Disable Telescope in local development for performance
        if ($this->app->environment('local')) {
            $this->app->register(TelescopeServiceProvider::class);
            $this->app->extend('telescope.config', function ($config) {
                $config['enabled'] = false;

                return $config;
            });
        }

        // Disable Debugbar in production and optionally in local for performance
        if ($this->app->environment(['production', 'staging'])) {
            if (class_exists(\Barryvdh\Debugbar\ServiceProvider::class)) {
                $this->app->register(\Barryvdh\Debugbar\ServiceProvider::class);
            }
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
        Paginator::useBootstrapFive();

        // Implicitly grant "Super Admin" role all permissions
        // This works in the app by using gate-related functions like auth()->user->can() and @can()
        Gate::before(function ($user) {
            return $user->hasRole('super_admin') ? true : null;
        });

        Password::defaults(fn (): Password => Password::min(12)
            ->mixedCase()
            ->numbers()
            ->uncompromised()
            ->rules([new NotExamplePassword, new PasswordWithoutNorman]));

        if (! $this->app->environment('local')) {
            URL::forceScheme('https');
        }
    }
}
