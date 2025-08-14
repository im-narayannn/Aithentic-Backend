<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Grinev\LaravelOpenSearchEngine\OpenSearchEngine;
use Laravel\Scout\EngineManager;
use OpenTelemetry\SDK\Trace\TracerProviderFactory;
use OpenTelemetry\API\Globals;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->registerTracerProvider();
    }

    /**
     * Register the Tracer Provider for OpenTelemetry.
     *
     * @return void
     */
    private function registerTracerProvider()
    {
        $provider = (new TracerProviderFactory())->create(
            [
                'OTEL_TRACES_EXPORTER' => config('opentelemetry.exporter.exporter'),
                'OTEL_EXPORTER_OTLP_ENDPOINT' => config('opentelemetry.exporter.endpoint'),
            ]
        );
        \OpenTelemetry\API\Globals::tracerProvider($provider);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        if (!$this->app->isLocal()) {
            URL::forceScheme('https');
        }
    }
}
