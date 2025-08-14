<?php

namespace App\Repository;

use App\Services\Traits\v8\ProjectConstantTrait;
use App\Services\Traits\v8\CCMTrait;
use Illuminate\Support\Arr;
use App\Services\Traits\v8\QueryFilterHandlerTrait;
use App\Services\Traits\v8\SystemUserTrait;

/**
 * Class BaseRepository
 *
 * Acts as a base repository that provides shared functionality and constants
 * used across different repositories in the application.
 *
 * This class leverages traits to centralize the management of constants and
 * common CCM-related logic, ensuring consistency and reducing duplication.
 */
class BaseRepository
{
    // Use the ProjectConstantTrait to initialize constants used across the project.
    use ProjectConstantTrait, CCMTrait, QueryFilterHandlerTrait, SystemUserTrait;

    /**
     * Azure constant used to represent Azure-related logic or platform.
     */
    protected const AZURE = 'Microsoft Azure Cloud Utilization Service';

    /**
     * BaseRepository constructor.
     *
     * Initializes the constants required for the repository by calling the
     * initializeConstants` method. This ensures that all necessary constants
     * provided by the ProjectConstantTrait are properly set up and ready
     * for use in the repository.
     */
    public function __construct()
    {
        $this->initializeConstants();
    }

    /**
     * Recursively normalizes nested JSON strings within an associative array.
     *
     * Promotes valid nested JSON values (e.g., from "description" fields) to top-level keys
     * and safely handles recursive depth to avoid infinite loops or stack overflows.
     *
     * @param array $data      The input associative array to normalize.
     * @param int   $depth     Current recursion depth. Defaults to 0.
     * @param int   $maxDepth  Maximum allowed depth to prevent infinite recursion. Defaults to 3.
     *
     * @return array The normalized array with flattened nested JSON values.
     */
    protected function normalizeNestedJson(array $data, int $depth = 0, int $maxDepth = 3): array
    {
        // Prevent excessive or infinite recursion
        if ($depth > $maxDepth) {
            return $data;
        }

        $normalized = [];

        foreach ($data as $key => $value) {
            // Check if the current value is a JSON string
            if (is_string($value) && $this->isJson($value)) {
                $decoded = json_decode($value, true);

                // If decoded value is a valid associative array (not a list or scalar)
                if (is_array($decoded) && Arr::isAssoc($decoded)) {
                    // Recursively normalize the nested structure
                    $flattened = $this->normalizeNestedJson($decoded, $depth + 1, $maxDepth);

                    // Merge the flattened keys into the result and skip the original parent key
                    $normalized = array_merge($normalized, $flattened);
                    continue;
                }
            }

            // For non-JSON or non-associative array values, preserve as-is
            $normalized[$key] = $value;
        }

        return $normalized;
    }

    /**
     * Determines whether a string is a valid JSON representation.
     *
     * @param string $value The input string to validate.
     *
     * @return bool True if the string is valid JSON; otherwise, false.
     */
    protected function isJson(string $value): bool
    {
        json_decode($value);
        return json_last_error() === JSON_ERROR_NONE;
    }
}
