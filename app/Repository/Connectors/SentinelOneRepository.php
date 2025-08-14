<?php

namespace App\Repository\Connectors;

use App\Exceptions\CustomException;
use App\Models\Technology\TechAttributes;
use App\Repository\BaseRepository;
use App\Repository\Connectors\Columns\SentinelOneColumns;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class SentinelOneRepository extends BaseRepository
{
    private string $sentinelOneProductId;

    private string $sentinelOneBrandId;

    private const MATCHED_ASSETS_ALIAS = '.MatchedAssets as ma';

    private const ENTITY_ID_CAST = 'CAST(ma.EntityId AS UNSIGNED)';

    /**
     * ServiceNow constructor.
     */
    public function __construct()
    {
        $this->sentinelOneProductId = config('connector.sentinelone.productId');
        $this->sentinelOneBrandId = config('connector.sentinelone.brandId');
        $this->initializeConstants();
    }

    /**
     * Get the Brand Product ID for Tanium.
     *
     * @return int|null The Brand Product ID for ServiceNow, or null if not found.
     *
     * @throws CustomException If the query fails.
     */
    public function getSentinelOneBrandProductId(): ?int
    {
        try {
            $brandProductId = retrieveBrandProduct(
                $this->sentinelOneProductId,
                $this->sentinelOneBrandId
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
    private function buildSentinelOneBaseQuery($clientId, $workerId, $itemTechId, $brandProductId, $dataSourceId, $selectedColumns = ['*'])
    {
        return DB::connection($this->sipConnection) // Assuming $this->sipConnection = 'sip_preprod'
            ->table('SipSentinelOneAgent')
            ->select($selectedColumns)
            ->leftJoin($this->coreDatabaseName . self::MATCHED_ASSETS_ALIAS, function ($join) use ($dataSourceId) {
                $join->on(DB::raw(self::ENTITY_ID_CAST), '=', 'SipSentinelOneAgent.id')
                    ->where('ma.DataSourceId', '=', $dataSourceId)
                    ->where('ma.MatchedAssetsStatus', '=', ACTIVE);
            })
            ->leftJoin(DB::raw("{$this->coreDatabaseName}.ItemTech as it"), 'ma.itemTechId', '=', 'it.itemTechId')
            ->leftJoin('SipSentinelNetworkInterface', function ($join) {
                $join->on('SipSentinelNetworkInterface.sentinel_one_agent_id', '=', 'SipSentinelOneAgent.agent_id')
                    ->on('SipSentinelNetworkInterface.client_id', '=', 'SipSentinelOneAgent.client_id')
                    ->on('SipSentinelNetworkInterface.brand_product_id', '=', 'SipSentinelOneAgent.brand_product_id')
                    ->on('SipSentinelNetworkInterface.item_tech_id', '=', 'SipSentinelOneAgent.item_tech_id')
                    ->on('SipSentinelNetworkInterface.worker_id', '=', 'SipSentinelOneAgent.worker_id');
            })
            ->where('SipSentinelOneAgent.client_id', $clientId)
            ->where('SipSentinelOneAgent.worker_id', $workerId)
            ->where('SipSentinelOneAgent.item_tech_id', $itemTechId)
            ->where('SipSentinelOneAgent.brand_product_id', $brandProductId);
    }
    /**
     * Retrieves the asset listing from SentinelOne by joining related tables.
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
        $brandProductId,
        $dataSourceId,
        $perPage,
        $search,
        array $sortClauses = []
    ) {
        try {
            $selectedColumns = SentinelOneColumns::getSentinelOneAssetListingSelectedColumns();

            $query = $this->buildSentinelOneBaseQuery($clientId, $workerId, $itemTechId, $brandProductId, $dataSourceId,$selectedColumns);

            // Apply search and sort (already handled in your pattern)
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
    public function getSentinelOneSoftwareData(
        int $clientId,
        int $workerId,
        int $itemTechId,
        string $agentId,
        int $brandProductId,
        int $dataSourceId,
        int $perPage,
        ?string $search,
        array $sortClauses = []
    ) {
        try {
            $selectedColumns = SentinelOneColumns::getSelectedSoftwareColumns();

            $query = DB::connection($this->sipConnection)
                ->table('SipSentinelOneAgentApplication')
                ->leftJoin($this->coreDatabaseName . self::MATCHED_ASSETS_ALIAS, function ($join) use ($dataSourceId) {
                    $join->on(DB::raw(self::ENTITY_ID_CAST), '=', 'SipSentinelOneAgentApplication.id')
                        ->where('ma.DataSourceId', '=', $dataSourceId)
                        ->where('ma.MatchedAssetsStatus', '=', ACTIVE);
                })
                ->leftJoin(DB::raw("{$this->coreDatabaseName}.ItemTech as it"), 'ma.itemTechId', '=', 'it.itemTechId')
                ->select($selectedColumns)
                ->where('agent_id', $agentId)
                ->where('client_id', $clientId)
                ->where('worker_id', $workerId)
                ->where('item_tech_id', $itemTechId)
                ->where('brand_product_id', $brandProductId);

            $query = $this->applySearchFilter($query, $search, $selectedColumns);
            $query = $this->applySorting($query, $sortClauses);

            return $query->paginate($perPage);
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }


    public function getSentinelOneHardwareData(
        int $clientId,
        int $workerId,
        int $itemTechId,
        string $agentId,
        int $brandProductId,
        int $perPage,
        ?string $search,
        array $sortClauses = []
    ) {
        try {
            $selectedColumns = SentinelOneColumns::getSelectedHardwareColumns();
            $query =  DB::connection($this->sipConnection)
                ->table('SipSentinelOneAgent')
                ->select($selectedColumns)
                ->leftJoin('SipSentinelNetworkInterface', function ($join) {
                    $join->on('SipSentinelNetworkInterface.sentinel_one_agent_id', '=', 'SipSentinelOneAgent.id')
                        ->on('SipSentinelNetworkInterface.client_id', '=', 'SipSentinelOneAgent.client_id')
                        ->on('SipSentinelNetworkInterface.brand_product_id', '=', 'SipSentinelOneAgent.brand_product_id')
                        ->on('SipSentinelNetworkInterface.item_tech_id', '=', 'SipSentinelOneAgent.item_tech_id')
                        ->on('SipSentinelNetworkInterface.worker_id', '=', 'SipSentinelOneAgent.worker_id');
                })
                ->where('SipSentinelOneAgent.client_id', $clientId)
                ->where('SipSentinelOneAgent.worker_id', $workerId)
                ->where('SipSentinelOneAgent.agent_id', $agentId)
                ->where('SipSentinelOneAgent.item_tech_id', $itemTechId)
                ->where('SipSentinelOneAgent.brand_product_id', $brandProductId);

            $query = $this->applySearchFilter($query, $search, $selectedColumns);
            $query = $this->applySorting($query, $sortClauses);

            return $query->paginate($perPage);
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
            $selectedColumns = SentinelOneColumns::getSmartAssetSelectedColumns();
            $searchAbleColumns = SentinelOneColumns::getSmartAssetSearchColumns();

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

    public function getSentinelOneNetworkData(
        int   $clientId,
        int   $workerId,
        int   $itemTechId,
        int   $brandProductId,
        int   $agentId,
        int     $perPage,
        array $selectedCols,
        ?string $search     = null,
        array   $sortClauses = [],
    ) {

        $cols   = SentinelOneColumns::getSelectedNetworkColumns();
        $query = DB::connection($this->sipConnection)
            ->table('SipSentinelNetworkInterface')
            ->select($selectedCols)
            ->join('SipSentinelOneAgent', function ($join) {
                $join->on('SipSentinelNetworkInterface.sentinel_one_agent_id', '=', 'SipSentinelOneAgent.id')
                    ->on('SipSentinelNetworkInterface.client_id',           '=', 'SipSentinelOneAgent.client_id')
                    ->on('SipSentinelNetworkInterface.brand_product_id',    '=', 'SipSentinelOneAgent.brand_product_id')
                    ->on('SipSentinelNetworkInterface.worker_id',           '=', 'SipSentinelOneAgent.worker_id')
                    ->on('SipSentinelNetworkInterface.item_tech_id',        '=', 'SipSentinelOneAgent.item_tech_id');
            })
            ->where([
                ['SipSentinelNetworkInterface.client_id',           '=', $clientId],
                ['SipSentinelNetworkInterface.worker_id',           '=', $workerId],
                ['SipSentinelNetworkInterface.item_tech_id',        '=', $itemTechId],
                ['SipSentinelNetworkInterface.brand_product_id',    '=', $brandProductId],
                ['SipSentinelOneAgent.agent_id', '=', $agentId],
            ]);

        $query  = $this->applySearchFilter($query, $search, $cols);
        $query  = $this->applyMultipleSorting($query, $sortClauses);

        return $query->get();
    }

    public function getAADAssetsGrouped($clientId, $workerId, $dataSourceId, $perPage, $offset, $req)
    {
        try {
            $search = $req->OCSSearchInput ?? '';
            $searchableColumns = SentinelOneColumns::getUnmatchableAssetColumns();
            $dropDownColumns = $this->extractDropDownFilters($req);

            $baseQuery = $this->buildBaseAssetQuery($clientId, $workerId, $req->itemTechId, $dataSourceId);
            $finalQuery = $this->applyFilters($baseQuery, $search, $searchableColumns, $dropDownColumns)
                ->whereNotNull('Brand')
                ->whereNotNull('ProductDescription')
                ->selectRaw("
                    Brand,
                    ProductDescription,
                    DataSourceId,
                    COUNT(uuid) as count
                ")
                ->groupBy('Brand', 'ProductDescription', 'DataSourceId')
                ->orderBy('Brand', 'ASC')
                ->limit($perPage + 1)
                ->offset($offset)
                ->get();

            return [
                'data' => $finalQuery->slice(0, $perPage),
                'hasMore' => $finalQuery->count() > $perPage,
            ];
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function getAADAssetsWithBrand($clientId, $workerId, $dataSourceId, $req)
    {
        try {
            $search = $req->OCSSearchInput ?? '';
            $searchableColumns = SentinelOneColumns::getUnmatchableAssetColumns();
            $dropDownColumns = $this->extractDropDownFilters($req);

            $query = $this->applyFilters(
                $this->buildBaseAssetQuery($clientId, $workerId, $req->itemTechId, $dataSourceId),
                $search,
                $searchableColumns,
                $dropDownColumns
            )
                ->whereNotNull('Brand')
                ->whereNotNull('ProductDescription')
                ->orderBy('Brand', 'ASC');

            if ($req->Brand) {
                $query->where(DB::raw('TRIM(Brand)'), trim($req->Brand));
            }

            if ($req->ProductDescription) {
                $query->where('ProductDescription', $req->ProductDescription);
            } else {
                $query->whereNull('ProductDescription');
            }

            return $query->get();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function buildBaseAssetQuery($clientId, $workerId, $itemTechId, $dataSourceId)
    {
        $baseQuery = DB::connection($this->sipConnection)
            ->table('SipSentinelOneAgent as sa')
            ->leftJoin($this->coreDatabaseName . self::MATCHED_ASSETS_ALIAS, function ($join) use ($dataSourceId) {
                $join->on(DB::raw(self::ENTITY_ID_CAST), '=', 'sa.id')
                    ->where('ma.DataSourceId', '=', $dataSourceId)
                    ->where('ma.MatchedAssetsStatus', '=', ACTIVE);
            })
            ->whereNull('ma.MatchedAssetsId')
            ->leftJoin('SipSentinelNetworkInterface as san', function ($join) {
                $join->on('san.sentinel_one_agent_id', '=', 'sa.id')
                    ->on('san.client_id', '=', 'sa.client_id')
                    ->on('san.brand_product_id', '=', 'sa.brand_product_id')
                    ->on('san.item_tech_id', '=', 'sa.item_tech_id')
                    ->on('san.worker_id', '=', 'sa.worker_id');
            })
            ->selectRaw("
                sa.uuid as uuid,
                sa.model_name as Brand,
                sa.cpu_id as ProductDescription,
                sa.computer_name as HostName,
                CAST(sa.id AS CHAR) as EntityId,
                san.physical as MacAddress,
                null as Tag,
                sa.serial_number as SerialNumber,
                null as Subnet,
                JSON_UNQUOTE(JSON_EXTRACT(inet, '$[0]')) as IPAddress,
                ? as DataSourceId
            ", [$dataSourceId])
            ->where('sa.client_id', $clientId)
            ->where('sa.worker_id', $workerId)
            ->where('sa.item_tech_id', $itemTechId);

        return DB::connection($this->sipConnection)
            ->query()
            ->fromSub($baseQuery, 'asset_data');
    }

    private function extractDropDownFilters($req)
    {
        return [
            'Tag' => $req->OCSTags,
            'Subnet' => $req->OCSSubnet,
            'MacAddress' => $req->OCSMacAddress,
            'IPAddress' => $req->OCSIPAddress,
            'Brand' => $req->OCSBrand
        ];
    }

    private function applyFilters($query, $search, $searchableColumns, $dropDownColumns)
    {
        $query = $this->applySearchFilter($query, $search, $searchableColumns);
        return $this->applyDropDownFilter($query, $dropDownColumns);
    }

    public function getBrands($clientId, $workerId)
    {
        try {
            return DB::connection($this->sipConnection)
                ->table('SipSentinelOneAgent')
                ->where('client_id', $clientId)
                ->where('worker_id', $workerId)
                ->distinct()
                ->pluck('model_name')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function getMacAddresses($clientId, $workerId)
    {
        try {
            return DB::connection($this->sipConnection)
                ->table('SipSentinelNetworkInterface')
                ->where('client_id', $clientId)
                ->where('worker_id', $workerId)
                ->distinct()
                ->pluck('physical')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}
