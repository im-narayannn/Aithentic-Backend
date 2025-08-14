<?php

namespace App\Services\v8\Resolver;

use App\Services\v8\AADService;
use App\Services\v8\Connectors\IntuneService;
use App\Services\v8\Connectors\SentinelOneService;
use App\Services\v8\Connectors\ServiceNowService;
use App\Services\v8\Connectors\TaniumService;
use App\Services\v8\CrowdStrikeService;

class AADServiceResolver
{
    protected array $serviceMap = [
        'aad' => AADService::class,
        'crowdstrike' => CrowdStrikeService::class,
        'intune' => IntuneService::class,
        'tanium' => TaniumService::class,
        'servicenow' => ServiceNowService::class,
        'sentinelone' => SentinelOneService::class,
        // Add more mappings here
    ];

    public function resolve(?string $source): object
    {
        $source = strtolower($source);

        // Return the requested service if it exists; otherwise, default to AADService
        $serviceClass = $this->serviceMap[$source] ?? AADService::class;

        return app($serviceClass);
    }
}
