<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use OpenSearch\ClientBuilder;

class OpenSearchServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->singleton('opensearch', function ($app) {
        return (new ClientBuilder())
            ->setHosts([config('scout.opensearch.host') . ':' . config('scout.opensearch.port')])
            ->setBasicAuthentication(config('scout.opensearch.user'), config('scout.opensearch.pass'))
            ->setSSLVerification(true)
            ->build();
        });
    }
}
