<?php

namespace App\Providers;

use App\View\Composers\SiteNavigationComposer;
use Illuminate\Support\Facades\View;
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
        // Give the shared page layout its navigation data (see the composer class).
        View::composer('components.layouts.app', SiteNavigationComposer::class);
    }
}
