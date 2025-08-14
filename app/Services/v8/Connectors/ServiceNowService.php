<?php

namespace App\Services\v8\Connectors;

use App\Exceptions\CustomException;
use App\Models\DataSource;
use App\Repository\Connectors\Columns\ServiceNowColumns;
use App\Repository\Connectors\ServiceNowRepository;
use App\Services\Traits\v8\ConnectorTrait;
use App\Services\v8\BaseService;
use App\Utils\SortHandler;
use App\Services\Traits\v8\AADTrait;
use Illuminate\Http\Request;
use App\Repository\Connectors\Columns\AADColumns;

/**
 * Service class to handle Intune related operations
 */
final class ServiceNowService extends BaseService
{
    use ConnectorTrait, AADTrait;

    /**
     * Repository to handle Intune related database operations.
     */
    private ServiceNowRepository $serviceNowRepository;

    /**
     * Brand product ID for Intune.
     */
    private int $serviceNowBrandProductId;

    /**
     * Worker ID associated with the client and brand product.
     */
    private readonly int $serviceNowWorkerId;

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
    public function __construct(ServiceNowRepository $serviceNowRepository)
    {
        $this->initAuth();
        $this->serviceNowRepository = $serviceNowRepository;
        $this->serviceNowBrandProductId = $this->serviceNowRepository->getServiceNowBrandProductId();
        $this->clientId = $this->getClientId();
        $this->serviceNowWorkerId = $this->getWorkerId(
            clientId: $this->clientId,
            brandProductId: $this->serviceNowBrandProductId
        );
    }

    public function getAssetListing(Request $req)
    {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->search;
            $dataSourcesId = getHelperFunctions()->getDatasource(
                [DataSource::SERVICENOW_HARDWARE_DATASOURCE_NAME],
                'DataSourceId'
            )[0];
            $sort = empty($req->sort)
                ? []
                : SortHandler::getMultiSortClauses(
                    sortPayload: $req->sort,
                    allowedColumns: ServiceNowColumns::getServiceNowAssetListingSelectedColumns(),
                    defaultColumn: 'SipSnowCmdbComputer.assetTag',
                    defaultDirection: 'desc'
                );

            return $this->serviceNowRepository->getAssetListing(
                clientId: $this->clientId,
                workerId: $this->serviceNowWorkerId,
                itemTechId: $req->itemTechId,
                dataSourceId: $dataSourcesId,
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
                DataSource::SERVICENOW_HARDWARE_DATASOURCE_NAME,
                DataSource::SERVICENOW_SOFTWARE_DATASOURCE_NAME,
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
            return $this->serviceNowRepository->getSmartAssets(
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

    public function getServiceNowSoftwareDetails(Request $req)
    {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $searchInput = $req?->search;
            $sort = SortHandler::getSortClause(
                sortPayload: $req->sort,
                allowedColumns: ServiceNowColumns::getSelectedSoftwareColumns(),
                defaultColumn: 'SipSnowCmdbSoftware.softwareName',
                defaultDirection: 'asc'
            );

            $dataSoruceId = getHelperFunctions()->getDatasource(
                [DataSource::SERVICENOW_SOFTWARE_DATASOURCE_NAME],
                'DataSourceId'
            )[0];

            return $this->serviceNowRepository->getServiceNowSoftwareData(
                clientId: $this->clientId,
                workerId: $this->serviceNowWorkerId,
                sysId: $req->sysId,
                itemTechId: $req->itemTechId,
                dataSourceId : $dataSoruceId,
                perPage: $perPage,
                search : $searchInput,
                sortClauses : $sort
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getServiceNowHardwareDetails(Request $req)
    {
        try {
            $data = $this->serviceNowRepository->getServiceNowHardwareData(
                sysId: $req->sysId,
                clientId: $this->clientId,
                workerId: $this->serviceNowWorkerId,
                itemTechId: $req->itemTechId
            );

            $biosMapping = AADColumns::biosMappingColumns();
            $processorMapping = AADColumns::processorMappingColumns();
            $diskMapping = AADColumns::diskMappingColumns();
            $storageMapping = AADColumns::storageMappingColumns();

            $sectionData = array_fill_keys([
                'bios', 'processor', 'disks', 'memory', 'storage', 'videos', 'sounds', 'slots', 'ports', 'controllers'
            ], []);

            foreach ($data as $asset) {
                $sectionData['bios'][] = $this->extractSection($asset, $biosMapping);
                $sectionData['processor'][] = $this->extractSection($asset, $processorMapping);
                $sectionData['disks'][] = $this->extractSection($asset, $diskMapping);
                $sectionData['storage'][] = $this->extractSection($asset, $storageMapping);
            }

            return $sectionData;
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getUnmatchableAssets(Request $req)
    {
        try {
            $pageType  = $req->Page ?? ''; // Page type "next" or "prev"
            $perPage   = $req->PerPage ?? 100; // Per page length

            $dataSource = getHelperFunctions()->getDatasource(
                [DataSource::SERVICENOW_HARDWARE_DATASOURCE_NAME],
                "DataSourceId"
            );

            $dataSourceId = $dataSource[0] ?? null;

            $response = [];
            if (is_null($req->Type) || $req->Type === "OCS") {
                $offset = (($req->OCSPage ?? 1) - 1) * $perPage;
                $sourceAssets = $this->serviceNowRepository->getAssetsGrouped(
                    $this->clientId,
                    $this->serviceNowWorkerId,
                    $dataSourceId,
                    $perPage,
                    $offset,
                    $req
                );
                $response['OCSAssets'] = $sourceAssets['data']; // Exclude the last record
                $response['OCSHasMore'] = $sourceAssets['hasMore'];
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

    public function getUnmatchableDrilldownAssets(Request $req) {
        try {
            $itemTechId = $req->id ?? '';

            $dataSource = getHelperFunctions()->getDatasource(
                [DataSource::SERVICENOW_HARDWARE_DATASOURCE_NAME],
                "DataSourceId"
            );
            $dataSourceId = $dataSource[0] ?? null;

            if ($req->Type == "OCS") {
                return $this->serviceNowRepository->getAADAssetsWithBrand(
                    $this->clientId,
                    $this->serviceNowWorkerId,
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

    public function getAidentifyFilters() {
        try {
            $tags = $this->serviceNowRepository->getServiceNowTags(
                $this->clientId,
                $this->serviceNowWorkerId
            );

            $brands = $this->serviceNowRepository->getServiceNowBrands(
                $this->clientId,
                $this->serviceNowWorkerId
            );

            $macAddresses = $this->serviceNowRepository->getServiceNowMacAddresses(
                $this->clientId,
                $this->serviceNowWorkerId
            );

            return [
                'Tags' => $tags,
                'subnet' => [],
                'Brands' => $brands,
                'MacAddress' => $macAddresses,
            ];
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }
}
