<?php

namespace App\Console\Commands\Normalization\Interfaces;

/**
 * Interface ResponseBuilderInterface
 *
 * Defines the contract for building responses from processed data.
 */
interface ResponseBuilderInterface
{
    /**
     * Builds the response structure from serialized data.
     *
     * @param string $data The serialized data retrieved from the cache or other sources.
     * @return array The structured response containing processed data and additional information.
     */
    public function buildResponse(array $data): array;
}
