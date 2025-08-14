<?php

namespace App\Console\Commands\Normalization\Interfaces;

/**
 * Interface DataRetrieverInterface
 *
 * Defines a contract for retrieving data based on a given request.
 */
interface DataRetrieverInterface
{
    /**
     * Retrieves data based on the provided request object.
     *
     * @param object $request The input request object containing parameters for data retrieval.
     * @return array The retrieved data as an array.
     */
    public function retrieve(object $request): array;
}
