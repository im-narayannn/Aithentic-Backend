<?php

namespace App\Services\v8\Connectors;

use App\Exceptions\CustomException;
use App\Models\DataSource;
use App\Repository\Connectors\Columns\ServiceNowColumns;
use App\Services\Traits\v8\ConnectorTrait;
use App\Services\v8\BaseService;
use App\Utils\SortHandler;
use Illuminate\Http\Request;
use App\Repository\Connectors\Columns\SentinelOneColumns;
use App\Repository\Connectors\SentinelOneRepository;
use App\Services\Traits\v8\AADTrait;
use Illuminate\Support\Facades\Log;

/**
 * Service class to handle Intune related operations
 */
final class SentinelOneService extends BaseService
{
    use ConnectorTrait, AADTrait;

    /**
     * Repository to handle Intune related database operations.
     */
    private SentinelOneRepository $sentinelOneRepository;

    /**
     * Brand product ID for Intune.
     */
    private int $sentinelOneBrandProductId;

    /**
     * Worker ID associated with the client and brand product.
     */
    private readonly int $sentinelOneWorkerId;

    /**
     * Client ID of the authenticated user.
     */
    private readonly int $clientId;

    /**
     * Number of items to display per page.
     */
    protected $perPage = 50;

    /**
     * Constructor to initialize necessary dependencies and authorization.
     */
    public function __construct(SentinelOneRepository $serviceNowRepository)
    {
        $this->initAuth();
        $this->sentinelOneRepository = $serviceNowRepository;
        $this->sentinelOneBrandProductId = $this->sentinelOneRepository->getSentinelOneBrandProductId();
        $this->clientId = $this->getClientId();
        $this->sentinelOneWorkerId = $this->getWorkerId(
            clientId: $this->clientId,
            brandProductId: $this->sentinelOneBrandProductId
        );
    }

    public function getAssetListing(Request $req)
    {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->search;
            $dataSourceId = getHelperFunctions()->getDatasource(
                [DataSource::SENTINELONE_DATASOURCE_NAME],
                'DataSourceId'
            )[0];
            $sort = empty($req->sort)
                ? []
                : SortHandler::getMultiSortClauses(
                    sortPayload: $req->sort,
                    allowedColumns: SentinelOneColumns::getSentinelOneAssetListingSortColumns(),
                    defaultColumn: 'ComputerName',
                    defaultDirection: 'desc'
                );

            return $this->sentinelOneRepository->getAssetListing(
                clientId: $this->clientId,
                workerId: $this->sentinelOneWorkerId,
                itemTechId: $req->itemTechId,
                brandProductId: $this->sentinelOneBrandProductId,
                dataSourceId: $dataSourceId,
                perPage: $perPage,
                search: $searchInput,
                sortClauses: $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getSmartCreatedAssets(Request $req)
    {
        try {
            $dataSourceNames = [
                DataSource::SENTINELONE_DATASOURCE_NAME,
                DataSource::SENTINELONE_SOFTWARE_DATASOURCE_NAME,
            ];

            $sort = SortHandler::getSortClause(
                sortPayload: $req->Sort,
                allowedColumns: ServiceNowColumns::getSmartAssetSearchColumns(),
                defaultColumn: 'Tag',
                defaultDirection: 'asc'
            );

            $dataSourcesIds = getHelperFunctions()->getDatasource(
                $dataSourceNames,
                'DataSourceId'
            );

            $smartUserRoleId = $this->getSmartCreatorUserRoleId();
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->SearchInput;

            // Business logic would go here;
            return $this->sentinelOneRepository->getSmartAssets(
                clientId: $this->clientId,
                dataSourceIds: $dataSourcesIds,
                smartUserRoleId: $smartUserRoleId,
                perPage: $perPage,
                search: $searchInput,
                sortClauses: $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getSentinelOneSoftwareDetails(Request $req)
    {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->search;
            $dataSourceId = getHelperFunctions()->getDatasource(
                [DataSource::SENTINELONE_SOFTWARE_DATASOURCE_NAME],
                'DataSourceId'
            )[0];
            $sort = SortHandler::getSortClause(
                sortPayload: $req->sort,
                allowedColumns: SentinelOneColumns::getSelectedSoftwareColumns(),
                defaultColumn: 'SipSentinelOneAgentApplication.agent_application_name',
                defaultDirection: 'asc'
            );

            return $this->sentinelOneRepository->getSentinelOneSoftwareData(
                clientId: $this->clientId,
                workerId: $this->sentinelOneWorkerId,
                itemTechId: $req->itemTechId,
                agentId: $req->agentId,
                brandProductId: $this->sentinelOneBrandProductId,
                dataSourceId: $dataSourceId,
                perPage: $perPage,
                search: $searchInput,
                sortClauses: $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getSentinelOneHardwareDetails(Request $req)
    {
        try {

            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->search;
            $sort = SortHandler::getSortClause(
                sortPayload: $req->sort,
                allowedColumns: SentinelOneColumns::getSelectedHardwareColumns(),
                defaultColumn: 'SipSentinelOneAgent.computer_name',
                defaultDirection: 'asc'
            );

            return $this->sentinelOneRepository->getSentinelOneHardwareData(
                clientId: $this->clientId,
                workerId: $this->sentinelOneWorkerId,
                itemTechId: $req->itemTechId,
                agentId: $req->agentId,
                brandProductId: $this->sentinelOneBrandProductId,
                perPage: $perPage,
                search: $searchInput,
                sortClauses: $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    /**
     * Network‑interface listing for a SentinelOne agent.
     *
     * Route example:
     * GET /api/sentinel‑one/network‑details
     */
    public function getSentinelOneNetworkDetails(Request $req)
    {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);

            // ② Search term
            $searchInput = $req?->search;

            // ③ Sort clause (allowed columns are defined below)
            $sort = SortHandler::getSortClause(
                sortPayload: $req->sort,
                allowedColumns: SentinelOneColumns::getSelectedNetworkColumns(),
                defaultColumn: 'SipSentinelNetworkInterface.interface_name',
                defaultDirection: 'asc',
            );

            // ④ Delegate to repository
            return $this->sentinelOneRepository->getSentinelOneNetworkData(
                clientId: $this->clientId,
                workerId: $this->sentinelOneWorkerId,
                itemTechId: $req->itemTechId,
                brandProductId: $this->sentinelOneBrandProductId,
                agentId: $req->agentId,
                selectedCols: SentinelOneColumns::getSelectedNetworkColumns(),
                perPage: $perPage,
                search: $searchInput,
                sortClauses: [$sort],
            );
        } catch (\Throwable $e) {
            Log::info('Error in SentinelOneService@getSentinelOneNetworkDetails', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw new CustomException($e->getMessage());
        }
    }

    public function getUnmatchableAssets(Request $req)
    {
        try {
            $pageType  = $req->Page ?? ''; // Page type "next" or "prev"
            $perPage   = $req->PerPage ?? 100; // Per page length

            $dataSource = getHelperFunctions()->getDatasource(
                [DataSource::SENTINELONE_DATASOURCE_NAME],
                "DataSourceId"
            );
            $dataSourceId = $dataSource[0] ?? null;

            $response = [];
            if (is_null($req->Type) || $req->Type === "OCS") {
                $offset = (($req->OCSPage ?? 1) - 1) * $perPage;
                $ocsAssets = $this->sentinelOneRepository->getAADAssetsGrouped(
                    $this->clientId,
                    $this->sentinelOneWorkerId,
                    $dataSourceId,
                    $perPage,
                    $offset,
                    $req
                );
                $response['OCSAssets'] = $ocsAssets['data']; // Exclude the last record
                $response['OCSHasMore'] = $ocsAssets['hasMore'];
            }

            if (is_null($req->Type) || $req->Type === "System") {
                $systemAssets = $this->getSystemAssetsGrouped(
                    $this->clientId,
                    $pageType,
                    $perPage,
                    $req
                );
                $response['SystemAssets'] = $systemAssets->slice(0, $perPage); // Exclude the last record
                $response['SystemHasMore'] = $systemAssets->count() > $perPage;
            }
            return $response;
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getUnmatchableDrilldownAssets(Request $req)
    {
        try {
            $itemTechId = $req->id ?? '';

            $dataSource = getHelperFunctions()->getDatasource(
                [DataSource::SENTINELONE_DATASOURCE_NAME],
                "DataSourceId"
            );
            $dataSourceId = $dataSource[0] ?? null;

            if ($req->Type == "OCS") {
                return $this->sentinelOneRepository->getAADAssetsWithBrand(
                    $this->clientId,
                    $this->sentinelOneWorkerId,
                    $dataSourceId,
                    $req
                );
            }

            if ($req->Type == "System") {
                return $this->getSystemAssetsWithBrand($req, $this->clientId, $itemTechId);
            }
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getAidentifyFilters(Request $req)
    {
        try {
            $brands = $this->sentinelOneRepository->getBrands(
                $this->clientId,
                $this->sentinelOneWorkerId
            );

            $macaddresses = $this->sentinelOneRepository->getMacAddresses(
                $this->clientId,
                $this->sentinelOneWorkerId
            );

            return [
                'Tags' => [],
                'subnet' => [],
                'Brands' => $brands,
                'MacAddress' => $macaddresses,
            ];
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }
}
