<?php

namespace App\Repository\Connectors;

use App\Exceptions\CustomException;
use App\Models\Technology\TechAttributes;
use App\Repository\BaseRepository;
use App\Repository\Connectors\Columns\ServiceNowColumns;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class ServiceNowRepository extends BaseRepository
{
    private string $serviceNowProductId;

    private string $serviceNowBrandId;

    /**
     * ServiceNow constructor.
     */
    public function __construct()
    {
        $this->serviceNowProductId = config('connector.servicenow.productId');
        $this->serviceNowBrandId = config('connector.servicenow.brandId');
        $this->initializeConstants();
    }

    /**
     * Get the Brand Product ID for Tanium.
     *
     * @return int|null The Brand Product ID for ServiceNow, or null if not found.
     *
     * @throws CustomException If the query fails.
     */
    public function getServiceNowBrandProductId(): ?int
    {
        try {
            $brandProductId = retrieveBrandProduct(
                $this->serviceNowProductId,
                $this->serviceNowBrandId
            )?->BrandProductId;

            if ($brandProductId === null) {
                throw new CustomException('Brand Product ID not found for ServiceNow.');
            }

            return (int) $brandProductId;
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Build the base query for fetching software instance data along with related CI and asset details.
     *
     * @param  int  $clientId  The client identifier.
     * @param  int  $workerId  The worker identifier for the data pipeline.
     * @param  int  $itemTechId  The item technology identifier.
     * @param  int  $dataSourceId  The data source identifier for matching assets.
     * @param  array  $selectedColumns  The columns to be selected in the query.
     * @return \Illuminate\Database\Query\Builder
     */
    private function buildBaseQuery($clientId, $workerId, $itemTechId, $selectedColumns)
    {
        return DB::connection($this->sipConnection)
            ->table('SipSnowCmdbSoftwareInstance')
            ->select($selectedColumns)
            ->leftJoin('SipSnowCmdbSoftware', function ($join) {
                $join->on('SipSnowCmdbSoftwareInstance.clientId', '=', 'SipSnowCmdbSoftware.clientId')
                    ->on('SipSnowCmdbSoftwareInstance.workerId', '=', 'SipSnowCmdbSoftware.workerId')
                    ->on('SipSnowCmdbSoftwareInstance.itemTechId', '=', 'SipSnowCmdbSoftware.itemTechId')
                    ->on('SipSnowCmdbSoftwareInstance.softwareValue', '=', 'SipSnowCmdbSoftware.sysId');
            })
            ->join('SipSnowCmdbCi', function ($join) {
                $join->on('SipSnowCmdbSoftwareInstance.installedOnValue', '=', 'SipSnowCmdbCi.sysId')
                    ->on('SipSnowCmdbSoftwareInstance.clientId', '=', 'SipSnowCmdbCi.clientId')
                    ->on('SipSnowCmdbSoftwareInstance.workerId', '=', 'SipSnowCmdbCi.workerId')
                    ->on('SipSnowCmdbSoftwareInstance.itemTechId', '=', 'SipSnowCmdbCi.itemTechId');
            })
            ->where([
                ['SipSnowCmdbSoftwareInstance.workerId', '=', $workerId],
                ['SipSnowCmdbSoftwareInstance.clientId', '=', $clientId]
            ])
            ->when($itemTechId, fn($q) =>
                $q->where('SipSnowCmdbSoftwareInstance.itemTechId', $itemTechId)
            );
    }

    /**
     * Retrieves the asset listing from ServiceNow CMDB by joining related tables.
     *
     * @param  int  $clientId  The client ID.
     * @param  int  $workerId  The worker/pipeline ID.
     * @param  int  $itemTechId  The item technology ID.
     * @param  int  $dataSourceId  The data source ID for asset matching.
     * @param  int  $perPage  Number of records per page for pagination.
     * @param  string  $search  Search input string.
     * @param  array  $sortClauses  Optional sorting clauses.
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     *
     * @throws \App\Exceptions\CustomException
     */
    public function getAssetListing(
        $clientId,
        $workerId,
        $itemTechId,
        $dataSourceId,
        $perPage,
        $search,
        array $sortClauses = []
    ) {
        try {
            $selectedColumns = ServiceNowColumns::getServiceNowAssetListingSelectedColumns();
            $groupByColumns = ServiceNowColumns::getServiceNowAssetListGroupByColumns();

            $query = $this->buildBaseQuery($clientId, $workerId, $itemTechId, $selectedColumns)
                ->leftJoin(DB::raw("{$this->coreDatabaseName}.MatchedAssets as ma"), function ($join) use ($dataSourceId, $clientId) {
                    $join->on('SipSnowCmdbCi.sysId', '=', 'ma.EntityId')
                        ->where('ma.DataSourceId', '=', $dataSourceId)
                        ->where('ma.MatchedAssetsStatus', '=', ACTIVE)
                        ->where('ma.ClientId', '=', $clientId);
                })
                ->leftJoin(DB::raw("{$this->coreDatabaseName}.ItemTech as it"), 'ma.itemTechId', '=', 'it.itemTechId')
                ->leftJoin('SipSnowCmdbModel', function ($join) {
                    $join->on('SipSnowCmdbCi.modelValue', '=', 'SipSnowCmdbModel.sysId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCmdbModel.itemTechId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCmdbModel.workerId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCmdbModel.clientId');
                })
                ->leftJoin('SipSnowCoreCompany', function ($join) {
                    $join->on('SipSnowCmdbCi.manufacturerValue', '=', 'SipSnowCoreCompany.sysId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCoreCompany.itemTechId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCoreCompany.workerId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCoreCompany.clientId');
                })
                ->join('SipSnowCmdbComputer', function ($join) {
                    $join->on('SipSnowCmdbCi.sysId', '=', 'SipSnowCmdbComputer.sysId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCmdbComputer.clientId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCmdbComputer.workerId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCmdbComputer.itemTechId');
                })
                ->leftJoin('SipSnowAlmAsset', function ($join) {
                    $join->on('SipSnowCmdbComputer.assetValue', '=', 'SipSnowAlmAsset.sysId')
                        ->on('SipSnowCmdbComputer.itemTechId', '=', 'SipSnowAlmAsset.itemTechId')
                        ->on('SipSnowCmdbComputer.workerId', '=', 'SipSnowAlmAsset.workerId')
                        ->on('SipSnowCmdbComputer.clientId', '=', 'SipSnowAlmAsset.clientId');
                })
                ->groupBy(...$groupByColumns);

            $query = $this->applySearchFilter($query, $search, $selectedColumns);
            $query = $this->applyMultipleSorting($query, $sortClauses);

            return $query->paginate($perPage);
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    /**
     * Retrieves software data installed on a specific CI (Configuration Item) in ServiceNow.
     *
     * @param  int  $clientId  The client ID.
     * @param  int  $workerId  The worker/pipeline ID.
     * @param  string  $sysId  The sys_id of the CI (installedOnValue).
     * @param  int  $itemTechId  The item technology ID.
     * @param  int  $dataSourceId  The data source ID for asset matching.
     * @param  int  $perPage  Pagination size.
     * @param  string|null  $search  Optional search term.
     * @param  array  $sortClauses  Optional sorting clauses.
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     *
     * @throws \App\Exceptions\CustomException
     */
    public function getServiceNowSoftwareData(
        int $clientId,
        int $workerId,
        string $sysId,
        int $itemTechId,
        int $dataSourceId,
        int $perPage,
        ?string $search,
        array $sortClauses = []
    ) {
        try {
            $selectedColumns = ServiceNowColumns::getSelectedSoftwareColumns();

            $query = $this->buildBaseQuery($clientId, $workerId, $itemTechId, $selectedColumns)
                ->leftJoin(DB::raw("{$this->coreDatabaseName}.MatchedAssets as ma"), function ($join) use ($dataSourceId, $clientId) {
                    $join->on('SipSnowCmdbCi.sysId', '=', 'ma.EntityId')
                        ->where('ma.DataSourceId', '=', $dataSourceId)
                        ->where('ma.MatchedAssetsStatus', '=', ACTIVE)
                        ->where('ma.ClientId', '=', $clientId);
                })
                ->leftJoin(DB::raw("{$this->coreDatabaseName}.ItemTech as it"), 'ma.itemTechId', '=', 'it.itemTechId')
                ->leftJoin('SipSnowCoreCompany', function ($join) {
                    $join->on('SipSnowCmdbSoftware.manufacturerValue', '=', 'SipSnowCoreCompany.sysId')
                        ->on('SipSnowCmdbSoftware.itemTechId', '=', 'SipSnowCoreCompany.itemTechId')
                        ->on('SipSnowCmdbSoftware.workerId', '=', 'SipSnowCoreCompany.workerId')
                        ->on('SipSnowCmdbSoftware.clientId', '=', 'SipSnowCoreCompany.clientId');
                })
                ->where('SipSnowCmdbSoftwareInstance.installedOnValue', '=', $sysId);

            $query = $this->applySearchFilter($query, $search, $selectedColumns);
            $query = $this->applySorting($query, $sortClauses);

            return $query->paginate($perPage);
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }


    public function getServiceNowHardwareData(
        int $clientId,
        int $workerId,
        string $sysId,
        int $itemTechId,
    ) {
        try {
            $selectedColumns = ServiceNowColumns::getSelectedHardwareColumns();
            $groupByColumns = ServiceNowColumns::getSelectedHardwareGroupedColumns();
            return DB::connection($this->sipConnection)
                ->table('SipSnowCmdbCi')
                ->select($selectedColumns)
                ->leftJoin('SipSnowCmdbModel', function ($join) {
                    $join->on('SipSnowCmdbCi.modelValue', '=', 'SipSnowCmdbModel.sysId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCmdbModel.itemTechId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCmdbModel.workerId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCmdbModel.clientId');
                })
                ->leftJoin('SipSnowCoreCompany', function ($join) {
                    $join->on('SipSnowCmdbCi.manufacturerValue', '=', 'SipSnowCoreCompany.sysId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCoreCompany.itemTechId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCoreCompany.workerId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCoreCompany.clientId');
                })
                ->join('SipSnowCmdbComputer', function ($join) {
                    $join->on('SipSnowCmdbCi.sysId', '=', 'SipSnowCmdbComputer.sysId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCmdbComputer.clientId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCmdbComputer.workerId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCmdbComputer.ItemTechId');
                })
                ->where('SipSnowCmdbCi.clientId', $clientId)
                ->where('SipSnowCmdbCi.workerId', $workerId)
                ->where('SipSnowCmdbCi.itemTechId', $itemTechId)
                ->where('SipSnowCmdbCi.sysId', $sysId)
                ->groupBy($groupByColumns)
                ->get();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }


    /**
     * Retrieves a paginated list of smart assets based on filtering, searching, and sorting criteria.
     *
     * @param  int  $clientId  The ID of the client.
     * @param  array  $dataSourceIds  An array of data source IDs to filter matched assets.
     * @param  int  $smartUserRoleId  Role ID to filter user roles.
     * @param  int  $perPage  Number of records per page for pagination.
     * @param  string|null  $search  Search term to apply to search-enabled columns.
     * @param  array  $sortClauses  Sorting rules to apply on the result set.
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator Paginated result of smart assets.
     *
     * @throws CustomException When a query exception occurs.
     */
    public function getSmartAssets(
        int $clientId,
        array $dataSourceIds,
        int $smartUserRoleId,
        int $perPage,
        ?string $search,
        array $sortClauses = []
    ) {
        try {
            $selectedColumns = ServiceNowColumns::getSmartAssetSelectedColumns();
            $searchAbleColumns = ServiceNowColumns::getSmartAssetSearchColumns();

            $baseQuery = DB::connection($this->sipConnection)
                ->table(DB::raw("{$this->coreDatabaseName}.MatchedAssets as ma"))
                ->join(
                    DB::raw("{$this->coreDatabaseName}.ItemTech as it"),
                    'it.ItemTechId',
                    '=',
                    'ma.ItemTechId'
                )
                ->join(
                    DB::raw("{$this->coreDatabaseName}.Brand as b"),
                    'b.BrandId',
                    '=',
                    'it.BrandId'
                )
                ->join(
                    DB::raw("{$this->coreDatabaseName}.BrandProductMaster as bpm"),
                    'bpm.BrandProductId',
                    '=',
                    'it.BrandProductId'
                )
                ->join(
                    DB::raw("{$this->coreDatabaseName}.ItemTechAttributes as ita"),
                    'ita.ItemTechId',
                    '=',
                    'ma.ItemTechId'
                )
                ->join(
                    DB::raw("{$this->coreDatabaseName}.TechAttributes as tc"),
                    'tc.TechAttributesId',
                    '=',
                    'ita.AttributeId'
                )
                ->join(
                    DB::raw("{$this->coreDatabaseName}.UserRoleLink as url"),
                    'url.UserId',
                    '=',
                    'it.CreatedBy'
                )
                ->leftJoin(
                    'SipSnowCmdbComputer as sscc',
                    'sscc.sysId',
                    '=',
                    'ma.EntityId'
                )
                ->whereIn('ma.DataSourceId', $dataSourceIds)
                ->whereIn('tc.AttributeName', [
                    TechAttributes::COMPUTER_HOSTNAME,
                    TechAttributes::SERIAL_NO,
                    TechAttributes::MAC_ADDRESS,
                    TechAttributes::PRODUCT_VERSION,
                ])
                ->where([
                    ['url.RoleId', '=', $smartUserRoleId],
                    ['ma.ClientId', '=', $clientId],
                    ['ma.MatchedAssetsStatus', '=', ACTIVE],
                ])
                ->where(function ($q) {
                    $q->whereNull('sscc.assetTag')
                        ->orWhere('sscc.workerId', function ($subQuery) {
                            $subQuery->selectRaw('MAX(workerId)')
                                ->from('SipSnowCmdbComputer');
                        });
                })
                ->groupBy(
                    'ma.ItemTechId',
                    'it.ClientId',
                    'b.BrandName',
                    'it.AssetId',
                    'bpm.ProductId',
                    'ma.EntityId',
                    'ma.DataSourceId',
                    'sscc.assetTag',
                )
                ->select($selectedColumns);

            $query = DB::connection($this->sipConnection)
                ->query()
                ->fromSub($baseQuery, 'asset_data');

            $query = $this->applySearchFilter($query, $search, $searchAbleColumns);
            $query = $this->applySorting($query, $sortClauses);

            return $query->paginate($perPage);
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function getAssetsGrouped(
        $clientId,
        $workerId,
        $dataSourceId,
        $perPage,
        $offset,
        $data
    ) {
        try {
            $selectedColumns = ['*'];
            $search = $data->OCSSearchInput ?? '';
            $searchableColumns = [
                'SipSnowCoreCompany.name',
                'SipSnowCmdbComputer.macAddress',
            ];

            $dropDownColumns = $this->extractSourceDropDownFilters($data);

            $query = $this->buildBaseQuery($clientId, $workerId, null, $selectedColumns)
                ->leftJoin(DB::raw("{$this->coreDatabaseName}.MatchedAssets as ma"), function ($join) use ($dataSourceId, $clientId) {
                    $join->on('SipSnowCmdbCi.sysId', '=', 'ma.EntityId')
                        ->where('ma.DataSourceId', '=', $dataSourceId)
                        ->where('ma.MatchedAssetsStatus', '=', ACTIVE)
                        ->where('ma.ClientId', '=', $clientId);
                })
                ->whereNull('ma.MatchedAssetsId')
                ->leftJoin('SipSnowCmdbModel', function ($join) {
                    $join->on('SipSnowCmdbCi.modelValue', '=', 'SipSnowCmdbModel.sysId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCmdbModel.itemTechId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCmdbModel.workerId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCmdbModel.clientId');
                })
                ->leftJoin('SipSnowCoreCompany', function ($join) {
                    $join->on('SipSnowCmdbCi.manufacturerValue', '=', 'SipSnowCoreCompany.sysId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCoreCompany.itemTechId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCoreCompany.workerId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCoreCompany.clientId');
                })
                ->join('SipSnowCmdbComputer', function ($join) {
                    $join->on('SipSnowCmdbCi.sysId', '=', 'SipSnowCmdbComputer.sysId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCmdbComputer.clientId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCmdbComputer.workerId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCmdbComputer.ItemTechId');
                });

            $data = $this->applyFilters($query, $search, $searchableColumns, $dropDownColumns)
                ->whereNotNull('SipSnowCoreCompany.name')

                ->groupBy('SipSnowCoreCompany.name')
                ->select([
                    'SipSnowCoreCompany.name as Brand',
                    DB::raw("NULL as ProductDescription"),
                    DB::raw("'{$dataSourceId}' as DataSourceId"),
                    DB::raw("COUNT(DISTINCT SipSnowCmdbComputer.sysId) as count")
                ])

                ->orderBy('SipSnowCoreCompany.name', 'ASC')
                ->limit($perPage + 1)
                ->offset($offset)
                ->get();

            return [
                'data' => $data->slice(0, $perPage),
                'hasMore' => $data->count() > $perPage,
            ];

        } catch (\Exception $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function getAADAssetsWithBrand($clientId, $workerId, $dataSourceId, $req) {
        try {
            $search = $req->OCSSearchInput ?? '';
            $selectedColumns = ['*'];
            $searchableColumns = [
                'SipSnowCoreCompany.name',
                'SipSnowCmdbComputer.macAddress',
                'SipSnowCmdbComputer.ipAddress'
            ];
            $dropDownColumns = $this->extractSourceDropDownFilters($req);

            $currentPage = 1;
            if (isset($req->id)) {
                $currentPage = $req->id;
            }
            $perPage   = $req->PerPage ?? 100;
            $nextPage = $currentPage + 1;
            $offset = (($currentPage) - 1) * $perPage;

            $query = $this->buildBaseQuery($clientId, $workerId, null, $selectedColumns)
                ->leftJoin(DB::raw("{$this->coreDatabaseName}.MatchedAssets as ma"), function ($join) use ($dataSourceId, $clientId) {
                    $join->on('SipSnowCmdbCi.sysId', '=', 'ma.EntityId')
                        ->where('ma.DataSourceId', '=', $dataSourceId)
                        ->where('ma.MatchedAssetsStatus', '=', ACTIVE)
                        ->where('ma.ClientId', '=', $clientId);
                })
                ->whereNull('ma.MatchedAssetsId')
                ->leftJoin('SipSnowCmdbModel', function ($join) {
                    $join->on('SipSnowCmdbCi.modelValue', '=', 'SipSnowCmdbModel.sysId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCmdbModel.itemTechId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCmdbModel.workerId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCmdbModel.clientId');
                })
                ->leftJoin('SipSnowCoreCompany', function ($join) {
                    $join->on('SipSnowCmdbCi.manufacturerValue', '=', 'SipSnowCoreCompany.sysId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCoreCompany.itemTechId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCoreCompany.workerId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCoreCompany.clientId');
                })
                ->join('SipSnowCmdbComputer', function ($join) {
                    $join->on('SipSnowCmdbCi.sysId', '=', 'SipSnowCmdbComputer.sysId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCmdbComputer.clientId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCmdbComputer.workerId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCmdbComputer.ItemTechId');
                });

            $data = $this->applyFilters($query, $search, $searchableColumns, $dropDownColumns)
                ->whereNotNull('SipSnowCoreCompany.name')
                ->select([
                    DB::raw('MAX(SipSnowCmdbCi.assetTag) as Tag'),
                    DB::raw('MAX(SipSnowCmdbSoftware.ownedBy) as ConnectedUser'),
                    DB::raw('MAX(SipSnowCmdbCi.name) as HostName'),
                    DB::raw('NULL as WorkGroup'),
                    DB::raw('MAX(SipSnowCmdbComputer.ipAddress) as IPAddress'),
                    DB::raw('MAX(SipSnowCmdbComputer.macAddress) as MacAddress'),
                    DB::raw('NULL as Subnet'),
                    DB::raw('MAX(SipSnowCmdbComputer.macAddress) as Id'),
                    DB::raw('true as AgentInstalled'),
                    DB::raw('MAX(SipSnowCoreCompany.name) as Brand'),
                    DB::raw('MAX(SipSnowCmdbComputer.cpuName) as Processor'),
                    DB::raw('MAX(SipSnowCmdbComputer.serialNumber) as SerialNumber'),
                    DB::raw('MAX(SipSnowCmdbModel.name) as Model'),
                    DB::raw('MAX(SipSnowCoreCompany.name) as Manufacturer'),
                    DB::raw('MAX(SipSnowCmdbComputer.diskSpace) as Capacity'),
                    DB::raw('MAX(SipSnowCmdbComputer.sysId) as EntityId'),
                    DB::raw('NULL as ProductDescription'),
                    DB::raw('MAX(SipSnowCmdbComputer.assetName) as DefaultName'),
                    DB::raw("{$dataSourceId} as DataSourceId"),
                    DB::raw("{$nextPage} as GroupCombinationId"),
                ])
                ->groupBy('SipSnowCmdbComputer.sysId')
                ->orderBy(DB::raw('MAX(SipSnowCoreCompany.name)'), 'ASC');

            if ($req->Brand) {
                $data->where(DB::raw('TRIM(SipSnowCoreCompany.name)'), trim($req->Brand));
            }

            return $data->limit($perPage)->offset($offset)->get();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function getServiceNowTags($clientId, $workerId) {
        try {
            return $this->buildBaseQuery($clientId, $workerId, null, ['SipSnowCmdbCi.assetTag'])
                ->whereNotNull('SipSnowCmdbCi.assetTag')
                ->distinct()
                ->pluck('SipSnowCmdbCi.assetTag')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function getServiceNowBrands($clientId, $workerId) {
        try {
            return $this->buildBaseQuery($clientId, $workerId, null, ['SipSnowCoreCompany.name'])
                ->leftJoin('SipSnowCoreCompany', function ($join) {
                    $join->on('SipSnowCmdbCi.manufacturerValue', '=', 'SipSnowCoreCompany.sysId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCoreCompany.itemTechId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCoreCompany.workerId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCoreCompany.clientId');
                })
                ->whereNotNull('SipSnowCoreCompany.name')
                ->whereRaw("TRIM(SipSnowCoreCompany.name) != ''")
                ->distinct()
                ->pluck('SipSnowCoreCompany.name')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function getServiceNowMacAddresses($clientId, $workerId) {
        try {
            return $this->buildBaseQuery($clientId, $workerId, null, ['*'])
                ->join('SipSnowCmdbComputer', function ($join) {
                    $join->on('SipSnowCmdbCi.sysId', '=', 'SipSnowCmdbComputer.sysId')
                        ->on('SipSnowCmdbCi.clientId', '=', 'SipSnowCmdbComputer.clientId')
                        ->on('SipSnowCmdbCi.workerId', '=', 'SipSnowCmdbComputer.workerId')
                        ->on('SipSnowCmdbCi.itemTechId', '=', 'SipSnowCmdbComputer.itemTechId'); // Ensure proper casing
                })
                ->select('SipSnowCmdbComputer.macAddress')
                ->whereNotNull('SipSnowCmdbComputer.macAddress')
                ->whereRaw("TRIM(SipSnowCmdbComputer.macAddress) != ''")
                ->groupBy('SipSnowCmdbComputer.macAddress')
                ->pluck('SipSnowCmdbComputer.macAddress')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function extractSourceDropDownFilters($req) {
        return [
            'SipSnowCmdbCi.assetTag' => $req->OCSTags,
            'SipSnowCmdbComputer.macAddress' => $req->OCSMacAddress,
            'SipSnowCoreCompany.name' => $req->OCSBrand
        ];
    }

    private function applyFilters($query, $search, $searchableColumns, $dropDownColumns) {
        $query = $this->applySearchFilter($query, $search, $searchableColumns);
        return $this->applyDropDownFilter($query, $dropDownColumns);
    }
}
