<?php

namespace App\Services\v8;

use App\Services\Traits\v8\ProjectConstantTrait;
use App\Services\Traits\v8\AuthTrait;
use App\Services\Traits\v8\SystemUserTrait;
use App\Services\Traits\v8\ConnectorReportTrait;

/**
 * BaseService is an abstract class that serves as a foundational layer for other service classes.
 * It provides common functionality and ensures consistency across services in the application.
 *
 * Key Features:
 * - Implements reusable logic through traits.
 * - Initializes project-wide constants to ensure they are available throughout the
 *   service lifecycle.
 * - Acts as a base class for other services, promoting the DRY (Don't Repeat Yourself) principle.
 */
class BaseService
{
    // The trait contains methods or properties that define constants required for consistent behavior.
    // Auth trait provides methods for user authentication and authorization.
    use ProjectConstantTrait, AuthTrait, SystemUserTrait, ConnectorReportTrait;

    /**
     * The default page size for pagination.
     * This constant is used to define the number of items displayed per page in paginated results.
     */
    public const DEFAULT_PAGE_SIZE = 1;
    /**
     * Constructor for the BaseService class.
     */
    public function __construct()
    {
        // This method is responsible for setting up project-wide constants.
        $this->initializeConstants();
    }

    protected function initAuth(): self
    {
        $this->initializeAuth();
        return $this;
    }
    
    protected function extractSection(object $item, array $mapping): array
    {
        $section = [];

        foreach ($mapping as $outputKey => $key) {
            $section[$outputKey] = property_exists($item, $key) ? $item->$key : null;
        }
        return $section;
    }
}
