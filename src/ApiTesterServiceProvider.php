<?php

declare(strict_types=1);

namespace Anirban5400\LaravelApiTester;

use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

final class ApiTesterServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/api-tester.php', 'api-tester');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'api-tester');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        Livewire::addComponent('laravel-api-tester-workbench', class: Workbench::class);
        Livewire::addComponent('laravel-api-tester-admin', class: AdminWorkbench::class);

        $this->commands([GenerateCollections::class]);
    }
}
