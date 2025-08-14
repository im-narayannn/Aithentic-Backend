<?php

namespace App\Console\Commands\Normalization\Services;

use App\Console\Commands\Normalization\Interfaces\DataRetrieverInterface;
use App\Services\v8\Modules\Exports\TechnologyExport;
use App\Services\v8\AdvancedView;

/**
 * Class DataRetriever
 *
 * Provides an implementation of the DataRetrieverInterface to retrieve data
 * based on the request object using specific services.
 */
class DataRetriever implements DataRetrieverInterface
{
    /**
     * Retrieves data based on the provided request object.
     *
     * Depending on the properties of the request object, it delegates the data
     * retrieval to either the AdvancedView service or the TechnologyExport service.
     *
     * @param object $request The input request object containing parameters for data retrieval.
     * @return array The retrieved data as an array.
     */
    public function retrieve(object $request): array
    {
        // Check if the request has 'AdvancedView' enabled, and use the appropriate service
        return property_exists($request, 'AdvancedView') && $request->AdvancedView
            ? AdvancedView::getContractItems($request) // Retrieves data using AdvancedView service
            : TechnologyExport::get($request);        // Retrieves data using TechnologyExport service
    }
}
