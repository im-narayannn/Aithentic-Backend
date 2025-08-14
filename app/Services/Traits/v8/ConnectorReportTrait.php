<?php

declare(strict_types=1);

namespace App\Services\Traits\v8;

use App\Exceptions\CustomException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

trait ConnectorReportTrait
{
    use ProjectConstantTrait;

    private const ENCRYPTION_COLUMN = 'encryptionStatus';

    /**
     * Get encryption status for a client and brand product
     *
     * @param  string  $clientId  The client ID
     * @param  string  $brandProductId  The brand product ID
     * @return bool Returns true if encryption is enabled, false otherwise
     *
     * @throws CustomException If a database error occurs
     */
    public function isConnectorDataEncryptionEnabled(string $clientId, string $brandProductId): bool
    {
        try {
            $value = DB::connection($this->sipConnection)
                ->table('SipConnectorSettings as scs')
                ->join(
                    'SipIntegrationClient as sic',
                    'sic.IntegrationClientId',
                    '=',
                    'scs.sipIntegrationClientId'
                )
                ->where('sic.clientId', $clientId)
                ->where('sic.BrandProductId', $brandProductId)
                ->where('scs.settingKey', self::ENCRYPTION_COLUMN)
                ->value('scs.settingValue');

            // If value is null (not found in DB), return false
            return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Retrieves a list of ItemTechIds for a given BrandProductId and ClientId from the SIP integration.
     *
     * This method queries the SipIntegrationClient table to fetch ItemTechId values where the specified
     * BrandProductId and ClientId match, and the ProductTenantName is not empty.
     *
     * @param  int|string  $brandProductId  The ID of the brand product to filter records.
     * @param  int|string  $clientId  The ID of the client to filter records.
     * @return array<int> Returns an array of ItemTechId values matching the criteria.
     *
     * @throws \App\Exceptions\CustomException If a database query exception occurs.
     */
    public function getConnectorItemTechIds(int|string $brandProductId, int|string $clientId): array
    {
        try {
            return DB::connection($this->sipConnection)
                ->table('SipIntegrationClient')
                ->where('clientId', $clientId)
                ->where('BrandProductId', $brandProductId)
                ->where('ProductTenantName', '<>', '')
                ->pluck('ItemTechId')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Retrieves the BrandProductId based on the connector's configuration.
     *
     * @param  string  $connectorName  The name of the connector (case-insensitive key to configuration).
     * @return int The BrandProductId associated with the provided connector.
     *
     * @throws \App\Exceptions\CustomException If the BrandProduct is not found, or if an error occurs during retrieval.
     */
    public function getBrandProductIdForConnector(string $connectorName): int
    {
        $config = $this->getConnectorConfig($connectorName);

        try {
            $brandProduct = retrieveBrandProduct(
                productId: (string) $config['productId'],
                brandId: (int) $config['brandId']
            );

            if (! $brandProduct?->BrandProductId) {
                throw new CustomException(
                    message: "BrandProduct not found for connector: {$connectorName}",
                    statusCode: Response::HTTP_NOT_FOUND
                );
            }

            return (int) $brandProduct->BrandProductId;
        } catch (QueryException $e) {
            throw new CustomException(
                message: "Database error while retrieving BrandProduct: {$e->getMessage()}",
                statusCode: Response::HTTP_UNPROCESSABLE_ENTITY
            );
        } catch (\Throwable $e) {
            throw new CustomException(
                message: "Unexpected error while processing connector {$connectorName}: {$e->getMessage()}",
                statusCode: Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Retrieves connector configuration for the given connector name.
     *
     * @param  string  $connectorName  The name of the connector (used as key in config).
     * @return array The configuration array containing 'productId' and 'brandId'.
     *
     * @throws \App\Exceptions\CustomException If the configuration is missing or incomplete.
     */
    protected function getConnectorConfig(string $connectorName): array
    {
        $config = config("connector.$connectorName");

        if (empty($config)) {
            throw new CustomException(
                "Connector configuration not found for: {$connectorName}",
                Response::HTTP_NOT_FOUND
            );
        }

        if (! isset($config['productId'], $config['brandId'])) {
            throw new CustomException(
                "Missing 'productId' or 'brandId' in connector config for: {$connectorName}",
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        return $config;
    }

    /**
     * function to get the parent ItemTechId for a given ItemTechId.
     */
    public function getParentItemTechId(int|string $itemTechId): int
    {
        try {
            return DB::connection($this->coreConnection)
                ->table('ItemTechHierarchy')
                ->where('ItemTechChildId', $itemTechId)
                ->whereNotNull('ItemTechParentId')
                ->value('ItemTechParentId');
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Retrieve the latest WorkerId for a given client, brand product, and item tech ID.
     *
     * This method queries the 'SipWorker' table to find the maximum WorkerId where
     * the client, brand product, item tech ID, and status match the provided values.
     * If no matching record is found, it throws a CustomException.
     *
     * @param int $clientId The client identifier.
     * @param int $brandProductId The brand product identifier.
     * @param int $itemTechId The item technology identifier.
     *
     * @throws CustomException If no matching WorkerId is found or on query failure.
     */
    public function getWorkerIdByItemTechId($clientId, $brandProductId, $itemTechId)
    {
        try {
            $workerId = DB::connection($this->connection)
                ->table('SipWorker')
                ->selectRaw('ifnull(max(WorkerId), 0) as WorkerId')
                ->where([
                    'BrandProductId' => $brandProductId,
                    'ClientId' => $clientId,
                    'Status' => COMPLETED,
                    'ItemTechId' => $itemTechId
                ])->value('WorkerId');

            return $workerId ?? throw new CustomException('Worker ID not found for the given client and product');
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    /**
     * Retrieve the ProductTenantId for a given ItemTechId and BrandProductId.
     *
     * @param int $itemTechId The technical identifier of the item.
     * @param int $brandProductId The identifier for the brand product.
     *
     * @throws CustomException If the ProductTenantId is not found or if any query/exception occurs.
     */
    public function getProductTenantIdByItemTechId($itemTechId, $brandProductId)
    {
        try {
            $productTenantId = DB::connection($this->sipConnection)
                ->table('SipIntegrationClient')
                ->where([
                    'BrandProductId' => $brandProductId,
                    'ItemTechId' => $itemTechId
                ])
                ->value('ProductTenantId');
                
            if ($productTenantId === null) {
                throw new CustomException('Product Tenant ID not found for the given ItemTechId.');
            }

            return $productTenantId;
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\Throwable $e) {
            throw new CustomException($e->getMessage());
        }
    }
}
