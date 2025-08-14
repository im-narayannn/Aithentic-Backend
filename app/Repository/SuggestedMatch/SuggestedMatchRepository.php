<?php

namespace App\Repository\SuggestedMatch;

use Illuminate\Support\Facades\DB;
use App\Exceptions\CustomException;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Database\QueryException;
use App\Repository\BaseRepository;
use App\Repository\Connectors\Columns\AADColumns;
use App\Models\DataSource;
use App\Models\MatchedAssetsModel;
use App\Models\SuggestedMatchesData;
use App\Models\SuggestedMatchesMetaData;
use App\Models\Technology\ItemTech;
use  App\Models\Technology\TechAttributes;
use App\Models\Technology\TechCostAttribute;
use App\Models\User\UserClientLink;

class SuggestedMatchRepository extends BaseRepository {
    /**
     * AADRepository constructor.
     */
    public function __construct() {
        $this->initializeConstants();
    }

    public function getSystemQuery($clientId, $lastRun = null): \Illuminate\Database\Query\Builder {
        return DB::table("{$this->apiDbName}.ItemTech as it")
            ->join("{$this->apiDbName}.Brand as b", "b.BrandId", "=", "it.BrandId")
            ->join("{$this->apiDbName}.BrandProductMaster as bpm", "bpm.BrandProductId", "=", "it.BrandProductId")
            ->join("{$this->apiDbName}.AddressBook as ab", "ab.AddressBookId", "=", "it.AddressBookId")
            ->join("{$this->apiDbName}.LocationType as lt", "lt.LocationTypeId", "=", "ab.LocationTypeId")
            ->join("{$this->apiDbName}.Department as d", "d.DepartmentId", "=", "it.DepartmentId")
            ->join("{$this->apiDbName}.v_ItemAssigned as assign", "assign.ItemAssignedId", "=", "it.ItemAssignedId")
            ->leftJoin("{$this->apiDbName}.MatchedAssets as ma1", function ($join) {
                $join->on("ma1.ItemTechId", "=", "it.ItemTechId")
                    ->where("ma1.MatchedAssetsStatus", "Active");
            })
            ->where('it.ClientId', $clientId)
            ->where('it.ItemTechStatus', 'Active')
            ->whereNull("ma1.MatchedAssetsId")
            ->where('ab.DeletedAt', null)
            ->when(hasValue($lastRun), fn($q) => $q->where('it.UpdatedAt', '>=', $lastRun))
            ->select([
                'it.ItemTechId as System_ItemTechId',
                'b.BrandId as System_BrandId',
                'b.BrandName as System_Brand',
                'bpm.ProductId as System_ProductId',
                'bpm.ProductDescription as System_ProductDescription',
                'it.AssetId as System_AssetId',
                'it.DepartmentId as System_DepartmentId',
                'it.AddressBookId as System_AddressBookId',
                'lt.LocationTypeName as System_LocationName',
                'd.DepartmentName as System_DepartmentName',
                'assign.AssignedName as System_AssignedName',
                'it.ClientId as ClientId',
                DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Mac Address' AND ItemTechId = it.ItemTechId) as System_MacAddress"),
                DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Serial Number' AND ItemTechId = it.ItemTechId) as System_SerialNumber"),
                DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Computer/Host Name' AND ItemTechId = it.ItemTechId) as System_HostName")
            ]);
    }

    public function getSourceQueryJoiningWithSystemQuery($sourceQuery, $serialNumberQuery, $clientId): \Illuminate\Database\Query\Builder {
        try {
            return DB::connection($this->sipConnection)
                ->table($sourceQuery, 'SOURCE_QUERY_2')
                ->leftJoinSub($serialNumberQuery, 'ita', function ($join) {
                    $join->on('ita.SerialNumber', '=', 'Source_SerialNumber');
                })

                // Fetch matching MacAddress with OCS assets
                ->leftJoin("{$this->apiDbName}.MacAddress as mac", "mac.MacAddress", "=", "Source_MacAddress")
                ->leftJoin("{$this->apiDbName}.MacAddressItemTechLink as mail", "mail.MacAddressId", "=", "mac.MacAddressId")

                // Join with ItemTech table if any condition matches
                ->join("{$this->apiDbName}.ItemTech as it", function ($join) {
                    $join->on('it.ItemTechId', '=', 'ita.ItemTechId')
                        ->orOn('it.ItemTechId', '=', 'mail.ItemTechId');
                })

                // Fetch ItemTech related details
                ->leftJoin("{$this->apiDbName}.Brand as b", "b.BrandId", "=", "it.BrandId")
                ->leftJoin("{$this->apiDbName}.BrandProductMaster as bpm", "bpm.BrandProductId", "=", "it.BrandProductId")
                ->leftJoin("{$this->apiDbName}.AddressBook as ab", "ab.AddressBookId", "=", "it.AddressBookId")
                ->leftJoin("{$this->apiDbName}.LocationType as lt", "lt.LocationTypeId", "=", "ab.LocationTypeId")
                ->leftJoin("{$this->apiDbName}.Department as d", "d.DepartmentId", "=", "it.DepartmentId")
                ->leftJoin("{$this->apiDbName}.v_ItemAssigned as assign", "assign.ItemAssignedId", "=", "it.ItemAssignedId")

                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma1", function ($join) {
                    $join->on("ma1.ItemTechId", "=", "it.ItemTechId")
                        ->orOn("ma1.ItemTechId", "=", "mail.ItemTechId")
                        ->where("ma1.MatchedAssetsStatus", "Active");
                })

                ->where('it.ClientId', $clientId)
                ->where('it.ItemTechStatus', 'Active')
                ->whereNull("ma1.MatchedAssetsId")
                ->where('ab.DeletedAt', null)
                ->select([
                    'Source_Tag',
                    'Source_HostName',
                    'Source_IpAddress',
                    'Source_MacAddress',
                    'Source_Subnet',
                    'Source_Brand',
                    'Source_Brand as Source_Manufacturer',
                    'Source_ProductDescription',
                    'Source_ConnectedUser',
                    'Source_SerialNumber',
                    'Source_EntityId as EntityId',
                    'Source_DataSourceId as DataSourceId',
                    'Source_AgentInstalled as AgentInstalled',
                    'Source_DefaultName',
                    'it.ItemTechId as System_ItemTechId',
                    'b.BrandName as System_Brand',
                    'bpm.ProductId as System_ProductId',
                    'bpm.ProductDescription as System_ProductDescription',
                    'it.AssetId as System_AssetId',
                    'it.AddressBookId as System_AddressBookId',
                    'lt.LocationTypeName as System_LocationName',
                    'd.DepartmentName as System_DepartmentName',
                    'assign.AssignedName as System_AssignedName',
                    'it.ClientId as ClientId',
                    DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Mac Address' AND ItemTechId = it.ItemTechId) as System_MacAddress"),
                    DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Serial Number' AND ItemTechId = it.ItemTechId) as System_SerialNumber"),
                    DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Computer/Host Name' AND ItemTechId = it.ItemTechId) as System_HostName")
                ]);
        } catch (QueryException $e) {
            throw new CustomException('Database query error: ' . $e->getMessage(), Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function applySuggestedMatchesFiltersQuery($query) {
        try {
            $data = DB::connection($this->sipConnection)
                ->table($query, 'MainQuery1')
                ->selectRaw(
                    "
                    MainQuery1.*,
                    CASE WHEN (System_MacAddress = Source_MacAddress AND System_SerialNumber = Source_SerialNumber AND System_Brand = Source_Manufacturer AND System_HostName = Source_HostName AND (System_MacAddress != '' AND System_SerialNumber != '' AND System_HostName != '')) THEN 'All condition exists'
                    WHEN (System_SerialNumber = Source_SerialNumber AND System_Brand = Source_Manufacturer AND System_HostName = Source_HostName AND (System_SerialNumber != '' AND System_HostName != '') AND (System_MacAddress IS NULL OR System_MacAddress = '' OR Source_MacAddress IS NULL OR Source_MacAddress = '')) THEN 'SerialNumber & HostName'
                    WHEN (System_SerialNumber = Source_SerialNumber AND System_Brand = Source_Manufacturer AND System_MacAddress = Source_MacAddress AND System_SerialNumber != '' AND System_MacAddress != '' AND (System_HostName IS NULL OR System_HostName = '' OR Source_HostName IS NULL OR Source_HostName = '')) THEN 'MacAddress & SerialNumber'
                    WHEN (System_SerialNumber = Source_SerialNumber AND System_Brand = Source_Manufacturer AND System_SerialNumber != '' AND (System_MacAddress IS NULL OR System_MacAddress = '' OR Source_MacAddress IS NULL OR Source_MacAddress = '') AND (System_HostName IS NULL OR System_HostName = '' OR Source_HostName IS NULL OR Source_HostName = '')) THEN 'SerialNumber & Brand'
                    WHEN (System_MacAddress = Source_MacAddress AND System_HostName = Source_HostName AND System_MacAddress != '' AND Source_MacAddress != '' AND System_HostName != '' AND Source_HostName != '' AND (System_Brand IS NULL OR System_Brand = '' OR Source_Manufacturer IS NULL OR Source_Manufacturer = '' OR System_Brand = Source_Manufacturer) AND (System_SerialNumber IS NULL OR System_SerialNumber = '' OR Source_SerialNumber IS NULL OR Source_SerialNumber = '')) THEN 'MacAddress and HostName'
                    WHEN (System_MacAddress = Source_MacAddress AND System_MacAddress != '' AND Source_MacAddress != '' AND (System_Brand IS NULL OR System_Brand = '' OR Source_Manufacturer IS NULL OR Source_Manufacturer = '' OR System_Brand = Source_Manufacturer) AND (System_SerialNumber IS NULL OR System_SerialNumber = '' OR Source_SerialNumber IS NULL OR Source_SerialNumber = '') AND (System_HostName IS NULL OR System_HostName = '' OR Source_HostName IS NULL OR Source_HostName = '')) THEN 'MacAddress' ELSE NULL END as MatchingType"
                )
                ->havingRaw('MatchingType IS NOT NULL');
            return DB::connection($this->sipConnection)
                ->table($data, 'MainQuery')
                ->selectRaw("
                    MAX(Source_Tag) as Source_Tag,
                    MAX(Source_ConnectedUser) as Source_ConnectedUser,
                    MAX(Source_HostName) as Source_HostName,
                    MAX(Source_IpAddress) as Source_IpAddress,
                    MAX(Source_MacAddress) as Source_MacAddress,
                    MAX(Source_Subnet) as Source_Subnet,
                    MAX(AgentInstalled) as AgentInstalled,
                    MAX(Source_ProductDescription) as Source_ProductDescription,
                    MAX(Source_DefaultName) as Source_DefaultName,
                    MAX(Source_SerialNumber) as Source_SerialNumber,
                    MAX(Source_Manufacturer) as Source_Manufacturer,
                    MAX(Source_Brand) as Source_Brand,
                    MAX(EntityId) as EntityId,
                    MAX(DataSourceId) as DataSourceId,
                    System_ItemTechId,
                    MAX(System_Brand) as System_Brand,
                    MAX(System_ProductId) as System_ProductId,
                    MAX(System_ProductDescription) as System_ProductDescription,
                    MAX(System_AssetId) as System_AssetId,
                    MAX(System_LocationName) as System_LocationName,
                    MAX(System_DepartmentName) as System_DepartmentName,
                    MAX(System_AssignedName) as System_AssignedName,
                    MAX(ClientId) as ClientId,
                    MAX(System_MacAddress) as System_MacAddress,
                    MAX(System_SerialNumber) as System_SerialNumber,
                    MAX(System_HostName) as System_HostName,
                    MAX(MatchingType) as MatchingType
            ")
                ->groupByRaw('System_ItemTechId')
                ->havingRaw("COUNT(DISTINCT EntityId) = 1 AND COUNT(DISTINCT DataSourceId) = 1")
                ->get();
        } catch (QueryException $e) {
            throw new CustomException('Database query error: ' . $e->getMessage(), Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function getSerialNumberForSystemAssets($clientId, $serialNumberPlaceholder): \Illuminate\Database\Query\Builder {
        return DB::connection($this->sipConnection)
            ->table("{$this->apiDbName}.TechAttributes as ta")
            ->selectRaw("
                    ita.ItemTechId AS ItemTechId,
                    TechAttributeValue AS SerialNumber
                ")
            ->join("{$this->apiDbName}.ItemTechAttributes as ita", "ita.AttributeId", "=", "ta.TechAttributesId")
            ->join("{$this->apiDbName}.ItemTech as it", "it.ItemTechId", "=", "ita.ItemTechId")
            ->where("it.ClientId", $clientId)
            ->where('it.ItemTechStatus', 'Active')
            ->where('AttributeName', $serialNumberPlaceholder);
    }

    public function fetchSuggestedMatchFromTable(object $filter, int $clientId): array {
        try {
            $columnFilters = [
                'Source_Subnet' => 'OCSSubnet',
                'Source_Brand' => 'OCSBrand',
                'Source_MacAddress' => 'OCSMacAddress',
                'Source_Tag' => 'OCSTags',
                'System_Brand' => 'SystemBrand',
                'System_ProductId' => 'SystemProduct',
                'System_DepartmentName' => 'SystemDepartment',
                'System_LocationName' => 'SystemLocation',
            ];
            $response = $this->getSuggestedMatchesTable($clientId, $filter->dataSourceId)
                ->leftJoin(MATCHED_ASSETS_MA, function ($join) {
                    $join->on('ma.ItemTechId', '=', 'System_ItemTechId')
                        ->where('ma.MatchedAssetsStatus', ACTIVE);
                })
                ->whereNull('MatchedAssetsId')
                ->when($filter->has('ForceUnMatch') && count($filter->ForceUnMatch), function ($q) use ($filter) {
                    return $q->whereNotIn('SuggestedMatchesDataId', $filter->ForceUnMatch);
                })
                ->when($filter->OCSSearchInput, function ($query) use ($filter) {
                    $searchInput = "%{$filter->OCSSearchInput}%";
                    return $query->where(function ($query) use ($searchInput) {
                        $query->where('Source_Brand', 'LIKE', $searchInput)
                            ->orWhere('Source_ProductDescription', 'LIKE', $searchInput)
                            ->orWhere('Source_IPAddress', 'LIKE', $searchInput)
                            ->orWhere('Source_MacAddress', 'LIKE', $searchInput);
                    });
                })
                ->when($filter->SystemSearchInput, function ($query) use ($filter) {
                    $searchInput = "%{$filter->SystemSearchInput}%";
                    return $query->where(function ($query) use ($searchInput) {
                        $query->where('System_SerialNumber', 'LIKE', $searchInput)
                            ->orWhere('System_MacAddress', 'LIKE', $searchInput)
                            ->orWhere('System_Brand', 'LIKE', $searchInput)
                            ->orWhere('System_ProductId', 'LIKE', $searchInput)
                            ->orWhere('System_AssetId', 'LIKE', $searchInput);
                    });
                })
                ->selectRaw("
                    MAX(SuggestedMatchesDataId) AS SuggestedMatchesDataId,
                    MAX(JobId) AS JobId,
                    MAX(SuggestedMatchesData.ClientId) AS ClientId,
                    (SuggestedMatchesData.EntityId) AS EntityId,
                    (SuggestedMatchesData.DataSourceId) AS DataSourceId,
                    MAX(MatchingType) AS MatchingType,
                    MAX(AgentInstalled) AS AgentInstalled,
                    MAX(Source_Brand) AS Source_Brand,
                    MAX(Source_ConnectedUser) AS Source_ConnectedUser,
                    MAX(Source_DefaultName) AS Source_DefaultName,
                    MAX(Source_HardwareId) AS Source_HardwareId,
                    MAX(Source_HostName) AS Source_HostName,
                    MAX(Source_IpAddress) AS Source_IpAddress,
                    MAX(Source_MacAddress) AS Source_MacAddress,
                    MAX(Source_Manufacturer) AS Source_Manufacturer,
                    MAX(Source_ProductDescription) AS Source_ProductDescription,
                    MAX(Source_SerialNumber) AS Source_SerialNumber,
                    MAX(Source_Subnet) AS Source_Subnet,
                    MAX(Source_Tag) AS Source_Tag,
                    MAX(System_AssetId) AS System_AssetId,
                    MAX(System_AssignedName) AS System_AssignedName,
                    MAX(System_Brand) AS System_Brand,
                    MAX(System_DepartmentName) AS System_DepartmentName,
                    MAX(System_HostName) AS System_HostName,
                    MAX(System_ItemTechId) AS System_ItemTechId,
                    MAX(System_LocationName) AS System_LocationName,
                    MAX(System_MacAddress) AS System_MacAddress,
                    MAX(System_ProductDescription) AS System_ProductDescription,
                    MAX(System_ProductId) AS System_ProductId,
                    MAX(System_SerialNumber) AS System_SerialNumber
                ")
                ->groupByRaw('SuggestedMatchesData.EntityId, SuggestedMatchesData.DataSourceId')
                ->havingRaw("COUNT(DISTINCT SuggestedMatchesData.System_ItemTechId) = 1");
            foreach ($columnFilters as $column => $requestKey) {
                if ($filter->has($requestKey) && count($filter->$requestKey)) {
                    $response->whereIn($column, $filter->$requestKey);
                }
            }

            $perPage = request()->get('PerPage', ItemTech::PAGE_COUNT_10);

            $paginatedData = $response ? $response->paginate($perPage) : collect([]);

            return [
                'status' => Response::HTTP_OK,
                'data' => $paginatedData,
                'message' => ($paginatedData && $paginatedData->count() > 0)
                    ? __('message.fetched_successfully', ['name' => 'Suggested Matches'])
                    : __('message.no_data_found', ['name' => 'Suggested Matches']),
            ];
        } catch (QueryException $e) {
            throw new CustomException(
                'FetchSuggestedMatchesTable Function Error:- ' . $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    public function getSuggestedMatchesTable(int $clientId, int $dataSourceId): \Illuminate\Database\Eloquent\Builder {
        return SuggestedMatchesData::where('SuggestedMatchesData.ClientId', $clientId)
            ->where('SuggestedMatchesData.DataSourceId', $dataSourceId);
    }

    public function getSuggestedMatchesMetaTable(int $clientId, int $dataSourceId) {
        return SuggestedMatchesMetaData::where('ClientId', $clientId)
            ->where('DataSourceId', $dataSourceId);
    }

    public function getSuggestedMatchesMetaStatus(array $filters): \Illuminate\Support\Collection {
        return $this->getSuggestedMatchesMetaTable($filters['ClientId'], $filters['DataSourceId'])
            ->select(
                DB::raw("CASE
                        WHEN LastRunAt IS NULL THEN NULL
                        ELSE LastRunAt
                    END AS LatestCompletedAt"),
                DB::raw("CASE
                        WHEN ManuallyLastRunAt IS NULL
                            OR TIMESTAMPDIFF(HOUR, ManuallyLastRunAt, UTC_TIMESTAMP()) > 24
                        THEN true
                        ELSE false
                    END AS RerunStatus")
            )
            ->get();
    }

    public function getDataSourceTable(int $dataSourceId, array $columns = ['*']) {
        return DataSource::where('DataSourceId', $dataSourceId)
            ->when($columns, function ($query) use ($columns) {
                return $query->select($columns);
            });
    }

    public function getFilterOptions($clientId, $dataSourceId, $invalidIpMask) {
        $result = $this->getSuggestedMatchesTable($clientId, $dataSourceId)
            ->selectRaw('
                GROUP_CONCAT(DISTINCT Source_Brand) as brands,
                GROUP_CONCAT(DISTINCT Source_Tag) as tags,
                GROUP_CONCAT(DISTINCT Source_MacAddress) as macAddresses,
                GROUP_CONCAT(DISTINCT Source_IPAddress) as ipAddresses,
                GROUP_CONCAT(DISTINCT Source_Subnet) as subnets
                ')
            ->first();
        $brands = collect(explode(',', $result->brands));
        $tags = collect(explode(',', $result->tags));
        $macAddresses = collect(explode(',', $result->macAddresses));
        $ipAddresses = collect(explode(',', $result->ipAddresses));
        $subnets = collect(explode(',', $result->subnets));

        return [
            'Brands' => $brands->unique()->values(),
            'Tags' => $tags->unique()->values(),
            'MacAddress' => $macAddresses->unique(function ($item) {
                return strtolower($item);
            })->values(),
            'subnet' => $subnets->filter(function ($value) use ($invalidIpMask) {
                return !empty($value) && $value !== $invalidIpMask;
            })->unique()->values(),
            'ipAddress' => $ipAddresses->unique()->values()
        ];
    }

    public function getClientByUserId(int $userId) {
        return UserClientLink::where('UserId', $userId)
            ->select('ClientId', 'UserId')
            ->first();
    }

    public function getMatchedAssetsTable(int $clientId, int $dataSourceId, string $status = ACTIVE): \Illuminate\Database\Eloquent\Builder {
        return MatchedAssetsModel::where('ClientId', $clientId)
            ->where('DataSourceId', $dataSourceId)
            ->where('MatchedAssetsStatus', $status);
    }

    public function updateMetaTable(int $clientId, int $dataSourceId, string $status, $time = null, $isManuallyRun = null) {
        $this->getSuggestedMatchesMetaTable($clientId, $dataSourceId)
            ->updateOrInsert(
                ['ClientId' => $clientId, 'DataSourceId' => $dataSourceId],
                array_merge(
                    ['JobStatus' => $status],
                    $time ? ['LastRunAt' => $time] : [],
                    $isManuallyRun ? ['ManuallyLastRunAt' => $time] : []
                )
            );
    }

    public function checkSourceDataExists($clientId): bool {
        return DB::connection($this->sipConnection)
            ->table("{$this->sipDatabaseName}.SipAadClients as c")
            ->where('client_id', $clientId)
            ->exists();
    }
}
