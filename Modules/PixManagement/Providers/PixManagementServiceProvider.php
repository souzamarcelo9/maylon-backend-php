<?php

namespace Modules\PixManagement\Providers;

use Illuminate\Support\ServiceProvider;

class PixManagementServiceProvider extends ServiceProvider
{
    protected $moduleName = 'PixManagement';
    protected $moduleNameLower = 'pixmanagement';

    public function boot()
    {
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
    }

    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
    }

    protected function registerConfig()
    {
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'),
            $this->moduleNameLower
        );
    }

    protected function registerViews()
    {
        $this->loadViewsFrom(
            module_path($this->moduleName, 'Resources/views'),
            $this->moduleNameLower
        );
    }

    public function provides()
    {
        return [];
    }
}
