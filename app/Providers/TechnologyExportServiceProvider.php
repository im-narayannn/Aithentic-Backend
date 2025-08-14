<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\v8\Modules\Exports\TechnologyExport;
use Illuminate\Support\Facades\Log;

class TechnologyExportServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->bind('TechnologyExport', function($app){
            Log::info('Resolving TechnologyExport...');
            return new TechnologyExport();
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //TechnologyExportFacade::shouldProxyTo(TechnologyExport::class);
    }
}
