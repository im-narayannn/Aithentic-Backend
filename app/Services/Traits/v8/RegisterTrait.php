<?php

namespace App\Services\Traits\v8;

use Exception;
use Illuminate\Support\Facades\DB;

/**
 * @SuppressWarnings("php:S112")
 */
trait RegisterTrait
{
    /**
     * Fucntion used to add the entry in SipIntegrationClient table for new users
     * So new user can have the connectors
     */
    public function createConnectors($clientLink,)
    {
        try {
            $clientId = $clientLink->ClientId;
            // Fetch all connector configurations
            $connectorConfig = config('connector');

            // Check if the specific Microsoft 365 record exists
            $sipProductMicrosoft = DB::connection('mysql_sip')
                ->table('SipIntegrationClient')
                ->where([
                    'ClientId' => $clientLink->ClientId,
                    'BrandProductId' => retrieveBrandProduct(
                        $connectorConfig['m365']['productId'],
                        $connectorConfig['m365']['brandId'],
                    )->BrandProductId
                ])
                ->first();

            if (!$sipProductMicrosoft) {
                // Extract product-brand mappings from the configuration
                $products = [];
                foreach ($connectorConfig as $connector) {
                    $products[$connector['productId']] = intval($connector['brandId']);
                }

                $brandProducts = array_map(function ($product, $brand) {
                    return [
                        'BrandProductId' => retrieveBrandProduct($product, $brand)
                            ->BrandProductId
                    ];
                }, array_keys($products), $products);
                
                // Insert connection data into SipIntegrationClient table
                insertConnectionData($clientId, $brandProducts, $clientLink);
            }
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
}
