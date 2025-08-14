<?php

namespace App\Console\Commands\ITPerformance;

use Illuminate\Console\Command;
use App\Models\Clients\Client;
use App\Jobs\v8\CacheComponents\CacheComponent;
use App\Services\v8\ComponentCache\Components\BrandAndSupplierBudget;
use App\Services\v8\ComponentCache\Components\BrandBudget;
use App\Services\v8\ComponentCache\Components\CriticalAgedAssets;
use App\Services\v8\ComponentCache\Components\FiscalYearForecast;
use App\Services\v8\ComponentCache\Components\FiveYearForecast;
use App\Services\v8\ComponentCache\Components\ITSpendForecast;
use App\Services\v8\ComponentCache\Components\PastDueRenewals;
use App\Services\v8\ComponentCache\Components\SupplierAndLocationBudget;
use App\Services\v8\ComponentCache\Components\SupplierBudget;
use App\Services\v8\ComponentCache\Components\UpcomingEOLAssets;
use App\Services\v8\ComponentCache\Components\UpcomingRenewals;
use Illuminate\Support\Facades\Log;

class CacheItPerformanceComponents extends Command
{
    /**
     * If a client ID is given, we cache just that client;
     * otherwise we cache all clients in chunks of 100.
     */
    protected $signature = 'itperformance:cache-components
                        {--clientId= : (Optional) ID of the client to cache}';

    protected $description = 'Cache IT Performance dashboard components for one or all clients using Horizon queues';

    public function handle(): void
    {
        $components = [
            new ITSpendForecast(),
            new FiscalYearForecast(),
            new FiveYearForecast(),
            new CriticalAgedAssets(),
            new UpcomingRenewals(),
            new UpcomingEOLAssets(),
            new PastDueRenewals(),
            new BrandBudget(),
            new SupplierBudget(),
            new BrandAndSupplierBudget(),
            new SupplierAndLocationBudget()
        ];

        // ─── 1. Check whether a single‑client run was requested ─────────────────
        $clientId = $this->option('clientId');

        if ($clientId !== null) {
            /** @var \App\Models\Clients\Client|null $client */
            $client = Client::find($clientId);

            if (!$client) {
                $this->error("❌ Client with ID {$clientId} not found.");
                return;
            }

            Log::info("🔄 Starting cache dispatch for client {$clientId}");
            foreach ($components as $component) {
                Log::info("[Dispatching Job] Client ID: {$clientId}, Component: " . get_class($component));
                CacheComponent::dispatch($component, $clientId);
            }

            $this->info("✅ Caching jobs dispatched for client {$clientId}.");
            Log::info("✅ Caching jobs dispatched for client {$clientId}");
            return;
        }

        // ─── 2. Fallback to the original “all clients” path ─────────────────────
        if ($clientId === null) {
            Log::info('🔄 Starting cache dispatch for all clients');
            Client::query()
                ->where('ClientStatus', Client::ACTIVE)
                ->select('id')
                ->chunkById(100, function ($clients) use ($components) {
                    foreach ($clients as $client) {
                        foreach ($components as $component) {
                            // NOTE: Please make sure everybody in the team follow a consistent log pattern. This one is good.
                            Log::info("[Dispatching Job] Client ID: {$client->id}, Component: " . get_class($component));
                            CacheComponent::dispatch($component, $client->id)->onQueue('cache-components');
                        }
                    }
                });

            $this->info('✅ All caching jobs dispatched in chunks.');
            Log::info('✅ Caching jobs dispatched for all clients and components');
        }
    }
}
