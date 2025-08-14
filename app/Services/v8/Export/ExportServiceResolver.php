<?php

namespace App\Services\v8\Export;

use InvalidArgumentException;

class ExportServiceResolver
{
    public static function resolve(string $moduleName): ExportServiceInterface
    {
        return match ($moduleName) {
            SUBSCRIPTION_OVERVIEW        => app(M365SubscriptionOverviewExportService::class),
            USER_OVERVIEW                => app(M365UserOverviewExportService::class),
            AIDENTIFY_SMART_CREATED_ASSETS => app(AidentifySmartCreatedAssetsExportService::class),
            AIDENTIFY_CVE_BY_COMPUTER   => app(AidentifyCVEComputerExportService::class),
            AIDENTIFY_CVE_BY_SOFTWARE   => app(AidentifyCVESoftwareExportService::class),
            default       => throw new InvalidArgumentException("Unsupported module: {$moduleName}")
        };
    }
}
