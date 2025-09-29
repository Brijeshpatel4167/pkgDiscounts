<?php

namespace PkgDiscounts;

use Illuminate\Support\ServiceProvider;
use PkgDiscounts\Console\InstallDiscountsPackage;

class DiscountServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/discounts.php', 'discounts'
        );
    }

    public function boot()
    {
        // Publish config
        $this->publishes([
            __DIR__.'/../config/discounts.php' => config_path('discounts.php'),
        ], 'discounts-config');

        // Publish migrations
        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'discounts-migrations');

        // Load migrations
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        // Register commands
        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallDiscountsPackage::class,
            ]);
        }
    }
}