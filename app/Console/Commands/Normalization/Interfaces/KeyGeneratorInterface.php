<?php

namespace App\Console\Commands\Normalization\Interfaces;

/**
 * Interface KeyGeneratorInterface
 *
 * Defines a contract for generating unique cache keys based on a given request.
 */
interface KeyGeneratorInterface
{
    /**
     * Generates a unique key for caching based on the properties of the input request.
     *
     * @param object $request The input request object containing properties to determine the key.
     * @return string|null The generated key as a string, or null if the request is invalid or incomplete.
     */
    public function generateKey(object $request): ?string;
}
