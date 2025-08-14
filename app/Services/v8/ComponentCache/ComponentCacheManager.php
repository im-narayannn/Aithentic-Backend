<?php

namespace App\Services\v8\ComponentCache;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;

class ComponentCacheManager
{
    public function get(ComponentCacheable $component, int $clientId): array
    {
        $key = $component->key($clientId);
        $cached = Redis::get($key);

        if ($cached) {
            Log::info("[Cache Hit] {$key}");
            return json_decode($cached, true);
        }

        Log::info("[Cache Miss] {$key}, regenerating...");
        $data = $component->generate($clientId);
        Redis::setex($key, $component->ttl(), json_encode($data));
        Log::info("[Cache Set] {$key} set with TTL: {$component->ttl()} seconds");

        return $data;
    }

    public function refresh(ComponentCacheable $component, int $clientId): void
    {
        $key = $component->key($clientId);
        Log::info("[Cache Refresh] Refreshing {$key}");
        $data = $component->generate($clientId);
        Redis::setex($key, $component->ttl(), json_encode($data));
        Log::info("[Cache Refreshed] {$key} updated successfully");
    }

    public function invalidate(ComponentCacheable $component, int $clientId): void
    {
        $key = $component->key($clientId);
        Redis::del($key);
        Log::info("[Cache Invalidated] {$key} removed from Redis");
    }
}
