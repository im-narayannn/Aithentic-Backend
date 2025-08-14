<?php

namespace App\Console\Commands\Normalization\Services;

use App\Console\Commands\Normalization\Interfaces\ResponseBuilderInterface;

/**
 * Class ResponseBuilder
 *
 * Implements the ResponseBuilderInterface to construct a standardized response
 * containing data and optional headings based on the structure of the data.
 */
class ResponseBuilder implements ResponseBuilderInterface
{
    /**
     * Builds a response array containing the deserialized data and its headings.
     *
     * This method takes serialized data as input, deserializes it into a structured
     * format, and generates headings based on the keys of the first item in the data.
     *
     * @param array $data The serialized data to be processed.
     * @return array An associative array containing the response data and headings.
     */
    public function buildResponse(array $data): array
    {
        // Deserialize the serialized data into an array format
        //$techListing = unserialize($data);
        // Generate headings based on the structure of the deserialized data
        $headings = $this->generateHeadings($data);
        // Return the response array with the data and headings
        return [
            'Response' => $data,
            'Heading'  => $headings,
        ];
    }

    /**
     * Generates headings based on the keys of the first item in the array.
     *
     * This method checks the first item in the provided array to extract its keys,
     * which are then used as the headings. If the array is empty or invalid, it
     * returns an empty array.
     *
     * @param array $techListing The array of data items.
     * @return array An array of headings derived from the keys of the first item.
     */
    private function generateHeadings(array $techListing): array
    {
        // If the array has at least one item, extract and return its keys as headings
        return isset($techListing[0]) ? prepareHeaders((array)$techListing[0]) : [];
    }
}
