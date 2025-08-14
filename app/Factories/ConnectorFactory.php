<?php

namespace App\Factories;

use App\Interfaces\ConnectorInterface;
use App\Implementations\Connector\AwsConnector;
use App\Implementations\Connector\GenericConnector;
use Illuminate\Support\Facades\Log;

class ConnectorFactory {

    /**
     * Creates and returns an appropriate Connector instance based on the provided product ID.
     *
     * @param string $productId The product ID to determine the connector type.
     * @return ConnectorInterface|null Returns an instance of a Connector if a match is found, otherwise null.
     */

    public static function make($productId): ?ConnectorInterface {

       // Fetch connectors configuration from config file
        $connectors = config('connector');

        // Check if the product ID matches the AWS configuration and return AwsConnector
        if ($productId === config('connector.aws.productId')) {
            return new AwsConnector();
        }

        foreach ($connectors as $config) {
            if (isset($config['productId']) && $config['productId'] === $productId) {
                // Ensure the loginUrl is present and is a string
                if (isset($config['loginUrl']) && is_string($config['loginUrl'])) {
                    return new GenericConnector($config['loginUrl']);
                } else {
                    // Log or handle the missing/invalid loginUrl
                    Log::error("Invalid or missing loginUrl for productId: $productId");
                    return null;
                }
            }
        }

        // No matching connector found
        return null;
    }
}
