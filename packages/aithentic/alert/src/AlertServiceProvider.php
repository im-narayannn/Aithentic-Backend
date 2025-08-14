<?php

namespace Aithentic\Alert;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;

class AlertServiceProvider extends ServiceProvider
{
    /**
     * Indicates if loading of the provider is deferred.
     *
     * @var bool
     */
    protected $defer = false;

    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        // This is used to register other methods
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        $versions = ['v1', 'v7', 'v8']; // Add more versions as needed

        foreach ($versions as $version) {
            Route::group(
                $this->routeConfigure($version),
                function () use ($version) {
                    $this->loadRoutesFrom(
                        __DIR__ . "/../routes/api/{$version}.php"
                    );
                }
            );
        }
    }

    /**
     * This is used to configure route endpoint
     *
     * @return string[]
     */
    protected function routeConfigure(string $version)
    {
        return [
            'prefix' => "api/{$version}",
            'namespace' => "Aithentic\\Account\\Http\\Controllers\\api\\{$version}",
            'middleware' => 'auth:api'
        ];
    }
}
