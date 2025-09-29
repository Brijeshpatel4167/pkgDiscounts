<?php

namespace PkgDiscounts\Console;

use Illuminate\Console\Command;

class InstallDiscountsPackage extends Command
{
    protected $signature = 'discounts:install';
    protected $description = 'Install the Discounts package';

    public function handle()
    {
        $this->info('Installing PkgDiscounts Package...');

        // Publish config
        $this->call('vendor:publish', ['--tag' => 'discounts-config']);

        // Publish migrations
        $this->call('vendor:publish', ['--tag' => 'discounts-migrations']);

        // Run migrations
        $this->call('migrate');

        $this->info('PkgDiscounts Package installed successfully.');
    }
}