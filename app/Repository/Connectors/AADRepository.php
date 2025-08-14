<?php

namespace App\Repository\Connectors;

use Illuminate\Support\Facades\DB;
use App\Exceptions\CustomException;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Database\QueryException;
use App\Repository\BaseRepository;
use App\Repository\Connectors\Columns\AADColumns;
use App\Models\DataSource;
use  App\Models\Technology\TechAttributes;


class AADRepository extends BaseRepository
{


    private string $aadproductId;
    private string $aadBrandId;

    private const AAD_HOST_TYPE = 'Host';

    /**
     * AADRepository constructor.
     */
    public function __construct()
    {
        $this->aadBrandId =config('connector.aad.brandId');
        $this->aadproductId = config('connector.aad.productId');
        $this->initializeConstants();
    }

    /**
     * Get the Brand Product ID for AAD.
     *
     * @return int|null The Brand Product ID for AAD, or null if not found.
     * @throws CustomException If the query fails.
     */
    public function getAADBrandProductId(): ?int
    {
        try {
            $brandProductId = retrieveBrandProduct($this->aadproductId, $this->aadBrandId)?->BrandProductId;

            return (int) $brandProductId
                ?? throw new CustomException('Brand Product ID not found for AAD');
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Get Asset Listing
     *
     * Fetches a paginated list of assets for a specific client and worker.
     * Each record contains various details about the asset, including its name, tag, and other attributes.
     *
     * @param int $clientId The ID of the client to filter assets.
     * @param int $workerId The ID of the worker to filter assets.
     * @param int $perPage  The number of records per page for pagination.
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     * @throws CustomException If the query fails.
     */
    public function getAssetListing($clientId, $workerId, $perPage, $search, array $sortClauses = [])
    {
        try {
            $searchAbleColumns = AADColumns::getSelectedAssetSearchedColumns();
            $selectedColumns = AADColumns::getSelectedAssetColumns();


            // Define the CTE subquery as a closure so we can use it as a join later
            $dynaAttrs = $this->getAssetListingDynamicAttributes($clientId, $workerId);

            $baseQuery = DB::connection($this->sipConnection)
                ->table('SipAadHosts as h')
                ->join('SipAadClients as c', function ($join) {
                    $join->on('c.client_id', '=', 'h.client_id')
                        ->on('c.item_tech_id', '=', 'h.item_tech_id')
                        ->on('c.worker_id', '=', 'h.worker_id')
                        ->on('h.host_client_id', '=', 'c.aad_client_id');
                })
                ->leftJoinSub($dynaAttrs, 'a1', function ($join) {
                    $join->on('a1.client_id', '=', 'c.client_id')
                         ->whereColumn('a1.worker_id', '=', 'c.worker_id')
                         ->whereColumn('a1.item_tech_id', '=', 'c.item_tech_id')
                         ->whereColumn('a1.parentable_id', '=', 'h.host_id');
                })
                ->where(function ($query) use ($clientId, $workerId) {
                    $query->where([
                            ['h.client_id', '=', $clientId],
                            ['h.worker_id', '=', $workerId],
                            ['h.uuid', '!=', ''],
                        ])
                        ->where(function ($subQuery) {
                            $subQuery->where('a1.parentable_type', self::AAD_HOST_TYPE)
                                     ->orWhereNull('a1.parentable_type');
                        });
                })
                ->whereNotNull('h.uuid')
                ->select($selectedColumns);

            $query = DB::connection($this->sipConnection)->query()
                ->fromSub($baseQuery, 'asset_data');

            $query = $this->applySearchFilter($query, $search, $searchAbleColumns);

            return $query
            ->when(!empty($sortClauses), function ($q) use ($sortClauses) {
                $this->applyMultipleSorting($q, $sortClauses);
            })
            ->when(empty($sortClauses), function ($q) {
                $q->orderByRaw('client_id, discovery_tag, hostName, uuid');
            })
            ->paginate($perPage);
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    private function getAssetListingDynamicAttributes($clientId, $workerId) {
        try{
            return DB::connection($this->sipConnection)
            ->table('SipAadCustom_Attributes')
            ->selectRaw("
            MAX(CASE WHEN fieldname = 'model' THEN fieldcontent END) AS model,
            MAX(CASE WHEN fieldname = 'manufacturer' THEN fieldcontent END) AS manufacturer,
            MAX(CASE WHEN fieldname = 'current_user' THEN fieldcontent END) AS `current_user`,
            MAX(CASE WHEN fieldname = 'local_ip' THEN fieldcontent END) AS local_ip,
            MAX(CASE WHEN fieldname = 'os' THEN fieldcontent END) AS os,
            MAX(CASE WHEN fieldname = 'serial' THEN fieldcontent END) AS serial,
            MAX(CASE WHEN fieldname = 'windows_version' THEN fieldcontent END) AS windows_version,
            client_id,
            worker_id,
            item_tech_id,
            parentable_id,
            parentable_type
        ")
        ->where([
            ['client_id', '=', $clientId],
            ['worker_id', '=', $workerId],
        ])
            ->whereIn('fieldname', [
                'model', 'manufacturer', 'current_user', 'local_ip', 'os', 'serial', 'windows_version'
            ])
            ->groupBy('client_id', 'worker_id', 'item_tech_id', 'parentable_id', 'parentable_type');
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }


    /**
     * Get AAD Hardware Details
     *
     * Fetches a paginated list of hardware details for a specific client and worker.
     * Each record contains various details about the hardware, including its name, tag, and other attributes.
     *
     * @param int $clientId The ID of the client to filter assets.
     * @param int $workerId The ID of the worker to filter assets.
     * @param int $perPage  The number of records per page for pagination.
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     * @throws CustomException If the query fails.
     */
    public function getAADHardwareData($uuid, $clientId, $workerId)
    {
        try {
            DB::connection($this->sipConnection)->statement("SET SESSION group_concat_max_len = 1000000");

            $headers = $this->getDynamicHeaders($uuid);

            // Before calling selectRaw, clean headers
            $headers = trim($headers);

            // Add comma ONLY IF headers are not empty
            $selectColumns = "
                t1.client_id,
                t1.item_tech_id,
                t1.worker_id,
                t1.full_tag,
                t1.tag_id,
                t1.inventory,
                t1.snmp,
                t1.metrics,
                t2.name AS hostName,
                t2.tag AS hostTag,
                t2.uuid AS hostUuid,
                t2.discovery_source,
                t2.discovery_tag,
                t3.kind,
                t3.parentable_type" .
                (!empty($headers) ? ", $headers" : "");

            return DB::connection($this->sipConnection)->table("SipAadClients AS t1")
                ->selectRaw($selectColumns)
                ->join("SipAadHosts AS t2", function ($join) {
                    $join->on('t2.host_client_id', '=', 't1.aad_client_id')
                        ->on('t2.client_id', '=', 't1.client_id')
                        ->on('t2.item_tech_id', '=', 't1.item_tech_id')
                        ->on('t2.worker_id', '=', 't1.worker_id');
                })
                ->join("SipAadCustom_Attributes AS t3", function ($join) {
                    $join->on('t2.host_id', '=', 't3.parentable_id')
                        ->on('t2.client_id', '=', 't3.client_id')
                        ->on('t2.item_tech_id', '=', 't3.item_tech_id')
                        ->on('t2.worker_id', '=', 't3.worker_id');
                })
                ->join("SipAadAdditional_Attributes AS t4", function ($join) {
                    $join->on('t4.custom_attribute_id', '=', 't3.custom_attr_id')
                        ->on('t3.client_id', '=', 't4.client_id')
                        ->on('t3.item_tech_id', '=', 't4.item_tech_id')
                        ->on('t3.worker_id', '=', 't4.worker_id');
                })
                ->where([
                    ['t2.client_id', '=', $clientId],
                    ['t2.worker_id', '=', $workerId],
                    ['t2.uuid', '=', $uuid]
                ])
                ->groupBy([
                    't1.client_id',
                    't1.item_tech_id',
                    't1.worker_id',
                    't1.full_tag',
                    't1.tag_id',
                    't1.inventory',
                    't1.snmp',
                    't1.metrics',
                    't2.name',
                    't2.tag',
                    't2.uuid',
                    't2.discovery_source',
                    't2.discovery_tag',
                    't3.kind',
                    't3.parentable_type'
                ])
                ->get()->toArray();
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function getDynamicHeaders($uuid)
    {
        $headerSql = "
            SELECT GROUP_CONCAT(DISTINCT
                CONCAT(
                    'MAX(CASE WHEN CONCAT(t3.fieldname, ''-'', t4.fieldname) = ''',
                    CONCAT(t3.fieldname, '-', t4.fieldname),
                    ''' THEN t4.fieldcontent END) AS `',
                    CONCAT(t3.fieldname, '-', t4.fieldname),
                    '`'
                )
                ORDER BY CONCAT(t3.fieldname, '-', t4.fieldname)
                SEPARATOR ', '
            ) AS headers
            FROM {$this->sipDatabaseName}.SipAadHosts t2
            INNER JOIN {$this->sipDatabaseName}.SipAadCustom_Attributes t3
                ON t2.host_id = t3.parentable_id
                AND t2.client_id = t3.client_id
                AND t2.item_tech_id = t3.item_tech_id
                AND t2.worker_id = t3.worker_id
            INNER JOIN {$this->sipDatabaseName}.SipAadAdditional_Attributes t4
                ON t4.custom_attribute_id = t3.custom_attr_id
                AND t3.client_id = t4.client_id
                AND t3.item_tech_id = t4.item_tech_id
                AND t3.worker_id = t4.worker_id
            WHERE t2.uuid = ?
        ";

        $headerResult = DB::connection($this->sipConnection)->selectOne($headerSql, [$uuid]);
        return $headerResult->headers ?? '';
    }

    public function getAADSoftwareData(
        int $clientId,
        int $workerId,
        string $uuid,
        int $itemTechId,
        int $perPage,
        ?string $search,
        array $sortClauses = []
    ) {
        try {
            $selectedColumns = AADColumns::getSelectedSoftwareColumns();

            $query = DB::connection($this->sipConnection)
                ->table('SipAadHosts')
                ->join('SipAadClients', function ($join) {
                    $join->on('SipAadClients.client_id', '=', 'SipAadHosts.client_id')
                        ->on('SipAadClients.item_tech_id', '=', 'SipAadHosts.item_tech_id')
                        ->on('SipAadClients.worker_id', '=', 'SipAadHosts.worker_id')
                        ->on('SipAadHosts.host_client_id', '=', 'SipAadClients.aad_client_id');
                })
                ->join('SipAadHostSoftwareMapping', function ($join) {
                    $join->on('SipAadHostSoftwareMapping.host_id', '=', 'SipAadHosts.host_id')
                        ->on('SipAadHostSoftwareMapping.client_id', '=', 'SipAadHosts.client_id')
                        ->on('SipAadHostSoftwareMapping.worker_id', '=', 'SipAadHosts.worker_id')
                        ->on('SipAadHostSoftwareMapping.item_tech_id', '=', 'SipAadHosts.item_tech_id');
                })
                ->join('SipAadSoftware_Attributes', function ($join) {
                    $join->on('SipAadSoftware_Attributes.software_attr_id', '=', 'SipAadHostSoftwareMapping.software_id')
                        ->on('SipAadSoftware_Attributes.client_id', '=', 'SipAadHosts.client_id')
                        ->on('SipAadSoftware_Attributes.worker_id', '=', 'SipAadHosts.worker_id')
                        ->on('SipAadSoftware_Attributes.item_tech_id', '=', 'SipAadHosts.item_tech_id');
                })
                ->where([
                    ['SipAadClients.client_id', '=', $clientId],
                    ['SipAadClients.worker_id', '=', $workerId],
                    ['SipAadClients.item_tech_id', '=', $itemTechId],
                    ['SipAadHosts.uuid', $uuid],
                ])
                ->select($selectedColumns);

            // Apply search filter
            $query = $this->applySearchFilter($query, $search, $selectedColumns);

            $query = $this->applySorting($query, $sortClauses);

            return $query->paginate($perPage);
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function getAADDeviceData(
        int $clientId,
        int $workerId,
        string $uuid,
        int $itemTechId,
        int $perPage,
        array $sortClauses = []
    ) {
        try {
            $selectedColumns = AADColumns::getDeviceSeletcedColumns();
            $query = DB::connection($this->sipConnection)
                ->table('SipAadHosts')
                ->join('SipAadClients', function ($join) {
                    $join->on('SipAadClients.client_id', '=', 'SipAadHosts.client_id')
                        ->on('SipAadClients.item_tech_id', '=', 'SipAadHosts.item_tech_id')
                        ->on('SipAadClients.worker_id', '=', 'SipAadHosts.worker_id')
                        ->on('SipAadHosts.host_client_id', '=', 'SipAadClients.aad_client_id');
                })
                ->join('SipAadDevices', function ($join) {
                    $join->on('SipAadHosts.host_id', '=', 'SipAadDevices.host_id')
                        ->on('SipAadHosts.worker_id', '=', 'SipAadDevices.worker_id')
                        ->on('SipAadHosts.client_id', '=', 'SipAadDevices.client_id')
                        ->on('SipAadHosts.item_tech_id', '=', 'SipAadDevices.item_tech_id');
                })
                ->where([
                    ['SipAadClients.client_id', '=', $clientId],
                    ['SipAadClients.worker_id', '=', $workerId],
                    ['SipAadClients.item_tech_id', '=', $itemTechId],
                    ['SipAadHosts.uuid', $uuid],
                ])
                ->select(
                    $selectedColumns
                );

            $query = $this->applySorting($query, $sortClauses);

            return $query->paginate($perPage);
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function getSmartAssets(
        int $clientId,
        array $dataSourceIds,
        int $smartUserRoleId,
        int $perPage,
        string|null $search,
        array $sortClauses = [],
        array $exportParams = []
    ) {
        try {
            $selectedColumns = AADColumns::getSmartAssetSelectedColumns();
            $searchAbleColumns = AADColumns::getSmartAssetSearchColumns();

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
                    "SipAadHosts as sah",
                    'sah.host_id',
                    '=',
                    'ma.EntityId'
                )
                ->whereIn('ma.DataSourceId', $dataSourceIds)
                ->whereIn('tc.AttributeName', [
                    TechAttributes::COMPUTER_HOSTNAME,
                    TechAttributes::SERIAL_NO,
                    TechAttributes::MAC_ADDRESS,
                    TechAttributes::PRODUCT_VERSION
                ])
                ->where([
                    ['url.RoleId', '=', $smartUserRoleId],
                    ['ma.ClientId', '=', $clientId],
                    ['ma.MatchedAssetsStatus', '=', ACTIVE]
                ])
                ->where(function ($q) {
                    $q->whereNull('sah.tag')
                      ->orWhere('sah.worker_id', function ($subQuery) {
                          $subQuery->selectRaw('MAX(worker_id)')
                                   ->from('SipAadHosts');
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
                    'sah.tag',
                )
                ->select($selectedColumns);

            $query = DB::connection($this->sipConnection)
                ->query()
                ->fromSub($baseQuery, 'asset_data');

            $query = $this->applySearchFilter($query, $search, $searchAbleColumns);
            $query = $this->applySorting($query, $sortClauses);

            if (!empty($exportParams)) {
                return $query->limit($exportParams['limit'])
                    ->offset($exportParams['offset'])
                    ->get();
            } else {
                return $query->paginate($perPage);
            }
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function getCVESoftwareData(
        $brandProductId,
        $clientId,
        $itemTechId,
        $softwareDataSourceId,
        $workerId,
        $perPage,
        $search,
        array $sortClauses = [],
        array $exportParams = []
    ) {
        try {
            $selectedColumns = AADColumns::getCVESoftwareDataColumns($softwareDataSourceId);
            $searchAbleColumns = AADColumns::getCVESoftwareDataSerachColumns();

            $baseQuery = DB::connection($this->sipConnection)
                ->table('SipAadCpeEntries as sa')
                ->select($selectedColumns)
                ->join('SipAadCpeEntriesCveEntries as sacce', function ($join) {
                    $join->on('sa.id', '=', 'sacce.cpe_entry_id');
                })

                ->join('SipAadCveEntries as sc', function ($join) {
                    $join->on('sacce.cve_entry_id', '=', 'sc.id')
                        ->on('sc.worker_id', '=', 'sa.worker_id');
                })

                ->join('SipAadSoftware_Attributes as sasa', function ($join) {
                    $join->on('sasa.cpe_entry_id', '=', 'sa.cpe_id')
                        ->on('sasa.worker_id', '=', 'sa.worker_id');
                })

                ->join('SipAadHostSoftwareMapping as sasm', function ($join) {
                    $join->on('sasm.software_id', '=', 'sasa.software_attr_id')
                        ->on('sasm.worker_id', '=', 'sa.worker_id');
                })

                ->join('SipAadHosts as sah', function ($join) {
                    $join->on('sah.host_id', '=', 'sasm.host_id');
                })
                ->leftJoin(
                    DB::raw("{$this->coreDatabaseName}.MatchedAssets as ma"),
                    function ($join) use ($softwareDataSourceId) {
                        $join->on('ma.EntityId', '=', 'sasa.entity_id')
                             ->where('ma.DataSourceId', '=', $softwareDataSourceId)
                             ->where('ma.MatchedAssetsStatus', '=', ACTIVE);
                    }
                )
                ->leftJoin(
                    DB::raw("{$this->coreDatabaseName}.ItemTech as it"),
                    'ma.ItemTechId',
                    '=',
                    'it.ItemTechId'
                )
                ->where([
                    ['sa.brand_product_id', '=', $brandProductId],
                    ['sa.client_id', '=', $clientId],
                    ['sa.item_tech_id', '=', $itemTechId],
                    ['sah.worker_id', '=', $workerId]

                ])->groupBy(
                    'ma.ItemTechId',
                    'it.AssetId',
                    'sasa.vendor_name',
                    'sasa.product_name',
                    'sasa.version_number',
                    'sc.cve_id',
                    'sc.cvss_score',
                    'sc.cve_url',
                );

            $query = DB::connection($this->sipConnection)->query()
                ->fromSub($baseQuery, 'cve_software_data');

            // Apply search filter
            $query = $this->applySearchFilter($query, $search, $searchAbleColumns);

            // Apply sorting
            $query = $this->applySorting($query, $sortClauses);

            if (!empty($exportParams)) {
                return $query->limit($exportParams['limit'])
                    ->offset($exportParams['offset'])
                    ->get();
            } else {
                return $query->paginate($perPage);
            }
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function getCVEComputerData(
        $brandProductId,
        $clientId,
        $itemTechId,
        $hardwareDataSourceId,
        $workerId,
        $perPage,
        $search,
        array $sortClauses = [],
        array $exportParams = []
    ) {
        try {
            $selectedColumns = AADColumns::getCVEComputerDataColumns();
            $searchAbleColumns = AADColumns::getCVEComputerDataSearchColumns();

            $baseQuery = DB::connection($this->sipConnection)
                ->table('SipAadCpeEntries as sa')
                ->select(...$selectedColumns)
                ->join('SipAadCpeEntriesCveEntries as sacce', function ($join) {
                    $join->on('sa.id', '=', 'sacce.cpe_entry_id');
                })
                ->join('SipAadCveEntries as sc', function ($join) {
                    $join->on('sacce.cve_entry_id', '=', 'sc.id')
                        ->on('sc.worker_id', '=', 'sa.worker_id');
                })
                ->join('SipAadSoftware_Attributes as sasa', function ($join) {
                    $join->on('sasa.cpe_entry_id', '=', 'sa.cpe_id')
                        ->on('sasa.worker_id', '=', 'sa.worker_id');
                })
                ->join('SipAadHostSoftwareMapping as sasm', function ($join) {
                    $join->on('sasm.software_id', '=', 'sasa.software_attr_id')
                        ->on('sasm.worker_id', '=', 'sa.worker_id');
                })
                ->join('SipAadHosts as sah', function ($join) {
                    $join->on('sah.host_id', '=', 'sasm.host_id');
                })
                ->leftJoin(
                    DB::raw("{$this->coreDatabaseName}.MatchedAssets as ma"),
                    function ($join) use ($hardwareDataSourceId) {
                        $join->on('ma.EntityId', '=', 'sah.host_id')
                             ->where('ma.DataSourceId', '=', $hardwareDataSourceId)
                             ->where('ma.MatchedAssetsStatus', '=', ACTIVE);
                    }
                )
                ->leftJoin(
                    DB::raw("{$this->coreDatabaseName}.ItemTech as it"),
                    'ma.ItemTechId',
                    '=',
                    'it.ItemTechId'
                )
                ->where([
                    ['sa.brand_product_id', '=', $brandProductId],
                    ['sa.client_id', '=', $clientId],
                    ['sa.item_tech_id', '=', $itemTechId],
                    ['sah.worker_id', '=', $workerId],
                ])->groupBy(
                    'ma.ItemTechId',
                    'it.AssetId',
                    'sasa.vendor_name',
                    'sasa.product_name',
                    'sasa.version_number',
                    'sc.cve_id',
                    'sc.cvss_score',
                    'sc.cve_url',
                    'sah.name',
                );

            $query = DB::connection($this->sipConnection)->query()
                ->fromSub($baseQuery, 'cve_data');

            // Apply search filter
            $query = $this->applySearchFilter($query, $search, $searchAbleColumns);

            // Apply sorting
            $query = $this->applySorting($query, $sortClauses);

            if (!empty($exportParams)) {
                return $query->limit($exportParams['limit'])
                    ->offset($exportParams['offset'])
                    ->get();
            } else {
                return $query->paginate($perPage);
            }
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    private function baseHostJoinQuery($clientId, $workerId)
    {
        return DB::connection($this->sipConnection)
            ->table("{$this->sipDatabaseName}.SipAadClients as c")
            ->join("{$this->sipDatabaseName}.SipAadHosts as h", function ($join) {
                $join->on('c.client_id', '=', 'h.client_id')
                    ->on('c.item_tech_id', '=', 'h.item_tech_id')
                    ->on('c.worker_id', '=', 'h.worker_id')
                    ->on('h.host_client_id', '=', 'c.aad_client_id');
            })
            ->where([
                ['c.client_id', '=', $clientId],
                ['c.worker_id', '=', $workerId],
            ])
            ->whereNotNull('h.uuid');
    }

    public function getAidentifyTags($clientId, $workerId) {
        try {
            return $this->baseHostJoinQuery($clientId, $workerId)
                ->distinct()
                ->pluck('h.tag')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function getAidentifySubnets($clientId, $workerId) {
        try {
            return $this->baseHostJoinQuery($clientId, $workerId)
                ->join('SipAadNetworks as n', function ($join) {
                    $join->on('c.client_id', '=', 'n.client_id')
                        ->on('c.item_tech_id', '=', 'n.item_tech_id')
                        ->on('c.worker_id', '=', 'n.worker_id')
                        ->on('h.network_id', '=', 'n.network_id');
                })
                ->whereNotNull('n.subnet')
                ->where('n.subnet', '!=', '')
                ->where('n.subnet', '!=', 'false')
                ->distinct()
                ->pluck('n.subnet')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function getAidentifyBrands($clientId, $workerId) {
        try {
            return $this->baseHostJoinQuery($clientId, $workerId)
                ->join(AAD_CUSTOM_ATTRIBUTES_ALIAS, function ($join) {
                    $join->on('h.host_id', '=', 'ca.parentable_id')
                        ->on('h.client_id', '=', 'ca.client_id')
                        ->on('h.item_tech_id', '=', 'ca.item_tech_id')
                        ->on('h.worker_id', '=', 'ca.worker_id');
                })
                ->where('ca.fieldname', 'manufacturer')
                ->where('ca.fieldcontent', '!=', '')
                ->distinct()
                ->pluck('ca.fieldcontent')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function getAidentifyMacAddresses($clientId, $workerId) {
        try {
            return $this->baseHostJoinQuery($clientId, $workerId)
                ->join(AAD_CUSTOM_ATTRIBUTES_ALIAS, function ($join) {
                    $join->on('h.host_id', '=', 'ca.parentable_id')
                        ->on('h.client_id', '=', 'ca.client_id')
                        ->on('h.item_tech_id', '=', 'ca.item_tech_id')
                        ->on('h.worker_id', '=', 'ca.worker_id');
                })
                ->join('SipAadAdditional_Attributes as aa', function ($join) {
                    $join->on('aa.custom_attribute_id', '=', 'ca.custom_attr_id')
                        ->on('ca.client_id', '=', 'aa.client_id')
                        ->on('ca.item_tech_id', '=', 'aa.item_tech_id')
                        ->on('ca.worker_id', '=', 'aa.worker_id');
                })
                ->where('ca.fieldname', 'network_adapter')
                ->where('aa.fieldname', 'macaddress')
                ->where('aa.fieldcontent', '!=', '')
                ->distinct()
                ->pluck('aa.fieldcontent')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function getAADAssetsGrouped($clientId, $workerId, $dataSourceId, $perPage, $offset, $req)
    {
        try {
            $search = $req->OCSSearchInput ?? '';
            $searchableColumns = AADColumns::getUnmatchableAssetColumns();
            $dropDownColumns = $this->extractDropDownFilters($req);

            $baseQuery = $this->buildBaseAssetQuery($clientId, $workerId, $dataSourceId);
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
            $searchableColumns = AADColumns::getUnmatchableAssetColumns();
            $dropDownColumns = $this->extractDropDownFilters($req);

            $query = $this->applyFilters(
                $this->buildBaseAssetQuery($clientId, $workerId, $dataSourceId),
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

    public function buildBaseAssetQuery($clientId, $workerId, $dataSourceId, array $suggestedMatches = [])
    {
        $mandatoryCustomAttributes = [
            'model',
            'manufacturer',
            'serial',
            'network_adapter'
        ];

        $mandatoryAdditionalAttributes = [
            'macaddress',
            'ipaddress'
        ];

        $baseQuery = $this->baseHostJoinQuery($clientId, $workerId)
            ->leftJoin("{$this->sipDatabaseName}.SipAadNetworks as n", function ($join) {
                $join->on('c.client_id', '=', 'n.client_id')
                    ->on('c.item_tech_id', '=', 'n.item_tech_id')
                    ->on('c.worker_id', '=', 'n.worker_id')
                    ->on('h.network_id', '=', 'n.network_id');
            })
            ->join($this->sipDatabaseName.'.'.AAD_CUSTOM_ATTRIBUTES_ALIAS, function ($join) use($mandatoryCustomAttributes) {
                $join->on('h.host_id', '=', 'ca.parentable_id')
                    ->on('h.client_id', '=', 'ca.client_id')
                    ->on('h.item_tech_id', '=', 'ca.item_tech_id')
                    ->on('h.worker_id', '=', 'ca.worker_id')
                    ->whereIn('ca.fieldname', $mandatoryCustomAttributes);
            })
            ->leftJoin("{$this->sipDatabaseName}.SipAadAdditional_Attributes as aa", function ($join) use($mandatoryAdditionalAttributes) {
                $join->on('aa.custom_attribute_id', '=', 'ca.custom_attr_id')
                    ->on('ca.client_id', '=', 'aa.client_id')
                    ->on('ca.item_tech_id', '=', 'aa.item_tech_id')
                    ->on('ca.worker_id', '=', 'aa.worker_id')
                    ->whereIn('aa.fieldname', $mandatoryAdditionalAttributes);
            })
            ->leftJoin($this->coreDatabaseName . '.MatchedAssets as ma', function ($join) use ($dataSourceId) {
                $join->on('ma.EntityId', '=', 'h.host_id')
                    ->where('ma.DataSourceId', '=', $dataSourceId)
                    ->where('ma.MatchedAssetsStatus', '=', ACTIVE);
            })
            ->whereNull('ma.MatchedAssetsId')
            ->where('ca.fieldcontent', '!=', '')
            ->whereNotNull('ca.fieldcontent')
            ->selectRaw("
                MAX(CASE WHEN ca.fieldname = 'model' THEN ca.fieldcontent END) AS ProductDescription,
                MAX(CASE WHEN ca.fieldname = 'manufacturer' THEN ca.fieldcontent END) AS Brand,
                MAX(CASE WHEN aa.fieldname = 'macaddress' THEN aa.fieldcontent END) AS MacAddress,
                MAX(CASE WHEN aa.fieldname = 'ipaddress' THEN aa.fieldcontent END) AS IPAddress,
                MAX(CASE WHEN ca.fieldname = 'serial' THEN ca.fieldcontent END) AS SerialNumber,
                h.name as HostName,
                n.subnet as Subnet,
                h.tag as Tag,
                h.uuid,
                h.host_id as EntityId,
                ? as DataSourceId
            ", [$dataSourceId])
            ->groupBy('h.name', 'n.subnet', 'h.tag', 'h.uuid', 'DataSourceId', 'h.host_id')
            ->when(!empty($suggestedMatches), function ($query) use ($suggestedMatches) {
                $query->limit($suggestedMatches['perPage'])
                    ->offset($suggestedMatches['offset']);
            });

        return !empty($suggestedMatches) ? $baseQuery : DB::connection($this->sipConnection)
            ->query()
            ->fromSub($baseQuery, 'asset_data');
    }

    private function applyFilters($query, $search, $searchableColumns, $dropDownColumns)
    {
        $query = $this->applySearchFilter($query, $search, $searchableColumns);
        return $this->applyDropDownFilter($query, $dropDownColumns);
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
}
