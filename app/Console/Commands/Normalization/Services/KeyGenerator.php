<?php

namespace App\Console\Commands\Normalization\Services;

use App\Console\Commands\Normalization\Interfaces\KeyGeneratorInterface;

/**
 * Class KeyGenerator
 *
 * Implements the KeyGeneratorInterface to generate unique Redis keys
 * based on the properties of the provided request object.
 */
class KeyGenerator implements KeyGeneratorInterface
{
    /**
     * Generates a Redis key based on the properties of the request object.
     *
     * This method maps specific properties in the request object to predefined
     * key prefixes. If a matching property is found, the prefix is combined
     * with the user's ID to generate a unique Redis key.
     *
     * @param object $request The input request object containing key properties.
     * @return string|null The generated key, or null if no matching property is found.
     */
    public function generateKey(object $request): ?string
    {
        // Define a mapping of request properties to key prefixes
        $keyMapping = [
            'All'       => 'export_technology_all',
            'Detail'    => 'export_technology_detail',
            'Partner'   => 'export_technology_partner',
            'Location'  => 'export_technology_location',
            'Component' => 'export_technology_component',
        ];

        // Iterate through the mapping and check for matching properties in the request
        foreach ($keyMapping as $property => $prefix) {
            if (property_exists($request, $property) && $request->{$property}) {
                // Return the generated key using the prefix and the UserId from the request
                return $prefix . '_' . $request->UserId;
            }
        }

        // Return null if no matching property is found
        return null;
    }
}
