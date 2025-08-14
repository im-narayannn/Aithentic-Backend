<?php

namespace App\Jobs\v8\CacheComponents;

use App\Services\v8\ComponentCache\ComponentCacheManager;
use App\Services\v8\ComponentCache\ComponentCacheable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CacheComponent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public ComponentCacheable $component,
        public int $clientId
    ) {}

    public function handle(ComponentCacheManager $cacheManager): void
    {
        Log::info("[Job Start] Caching component for client ID: {$this->clientId}");
        $cacheManager->refresh($this->component, $this->clientId);
        Log::info("[Job Success] CacheComponent completed for client ID: {$this->clientId}");
    }
}
