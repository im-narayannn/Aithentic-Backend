<?php

namespace App\Repository\Connectors;

use Illuminate\Support\Facades\DB;
use App\Repository\BaseRepository;
use App\Exceptions\CustomException;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Database\QueryException;
use App\Services\Traits\v8\ConnectorTrait;
use Illuminate\Support\Facades\Log;


class CostSavingRepository extends BaseRepository
{
    use ConnectorTrait;

    const APITYPE = 'ListUser';

    const SOURCENAME = 'SIP_M365';


    /**
     * Get Subscription Drop Down
     *
     * Fetches a paginated list of subscription SKUs for a specific client and worker.
     * Each record contains the display name of the Microsoft product and the SKU ID.
     *
     * @param int $clientId  The ID of the client to filter subscriptions.
     * @param int $workerId  The ID of the worker to filter subscriptions.
     * @param int $perPage   The number of records per page for pagination.
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     * @throws CustomException If the query fails.
     */
    public function getSubscriptionDropDownItems($clientId, $workerId, $itemTechId, $searchInput, $perPage)
    {
        try {

            // columns for searching
            $searchColumns = ['mls.ProductDisplayName'];

            $query = DB::connection($this->sipConnection)
                ->table('SipSubscriptionSku as sss')
                ->join(
                    'MicrosoftLicensingServicePlanReference as mls',
                    'sss.SkuId',
                    '=',
                    'mls.GuId'
                )
                ->select(
                    'mls.ProductDisplayName',
                    'sss.SkuId'
                )
                ->where([
                    ['sss.ClientId', '=', $clientId],
                    ['sss.WorkerId', '=', $workerId],
                    ['mls.Status', '=', ACTIVE],
                    ['sss.ItemTechId', '=', $itemTechId]
                ])
                ->groupBy(
                    'sss.SubscriptionSkuId',
                    'mls.ProductDisplayName',
                    'sss.SkuId'
                );

            // Applying Searching
            $query = $this->applySearchFilter($query, $searchInput, $searchColumns);

            return $query->paginate($perPage);
        } catch (QueryException $e) {
            // Handle any database errors by throwing a custom exception
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Fetch Paginated Overspend Analysis Data
     */
    public function fetchPaginatedOverspendAnalysisData(
        $unassignedDataQueryAndBindings,
        $disabledDataQueryAndBindings,
        $inactiveDataQueryAndBindings
    ) {
        try {
            $combinedRawQuery = "
                SELECT
                    SkuId,
                    ProductDisplayName,
                    MAX(UnassignedLicenses) AS UnassignedLicenses,
                    MAX(DisabledUsers) AS DisabledUsers,
                    MAX(InactiveUsers) AS InactiveUsers
                FROM (
                    SELECT
                        SkuId,
                        ProductDisplayName,
                        Unassigned AS UnassignedLicenses,
                        0 AS DisabledUsers,
                        0 AS InactiveUsers
                    FROM (
                        {$unassignedDataQueryAndBindings['query']}
                    ) AS u
                    UNION ALL
                    SELECT
                        SkuId,
                        ProductDisplayName,
                        0 AS UnassignedLicenses,
                        DisabledUsers,
                        0 AS InactiveUsers
                    FROM (
                        {$disabledDataQueryAndBindings['query']}
                    ) AS d
                    UNION ALL
                    SELECT
                        SkuId,
                        ProductDisplayName,
                        0 AS UnassignedLicenses,
                        0 AS DisabledUsers,
                        Inactive AS InactiveUsers
                    FROM (
                        {$inactiveDataQueryAndBindings['query']}
                    ) AS i
                ) AS combined
                GROUP BY SkuId, ProductDisplayName
                HAVING NOT (UnassignedLicenses = 0 AND DisabledUsers = 0 AND InactiveUsers = 0)
                ORDER BY SkuId
            ";

            // Merge bindings from all queries
            $bindings = array_merge(
                $unassignedDataQueryAndBindings['bindings'],
                $disabledDataQueryAndBindings['bindings'],
                $inactiveDataQueryAndBindings['bindings']
            );
            // Execute the query to fetch all using mysql_sip connection
            return DB::connection('mysql_sip')
                ->table(DB::raw("({$combinedRawQuery}) as overSpendAnalysisData"))
                ->select(['SkuId', 'ProductDisplayName', 'UnassignedLicenses', 'DisabledUsers', 'InactiveUsers'])
                ->setBindings($bindings)->get();
        } catch (QueryException $e) {
            // Handle any database errors by throwing a custom exception
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Get Unassigned Data
     *
     * Fetches unassigned data for a specific client and worker.
     * This includes the SKU ID, the number of unassigned units, and the product display name.
     *
     * @param int $clientId  The ID of the client to filter data.
     * @param int $workerId  The ID of the worker to filter data.
     * @return \Illuminate\Support\Collection
     * @throws CustomException If the query fails.
     */
    public function getUnassignedData($clientId, $workerId, $itemTechId, $subscriptionDropDownFilter)
    {
        try {
            // columns for drop down
            $dropDownColumns = ['sss.SkuId' => $subscriptionDropDownFilter];

            $query = DB::connection($this->sipConnection)
                ->table('SipSubscriptionSku as sss')
                ->select(
                    'sss.SkuId',
                    DB::raw('GREATEST(SUM(spu.Enabled) - SUM(sss.ConsumedUnits), 0) AS Unassigned'),
                    'mls.ProductDisplayName'
                )
                ->join('SipPrepaidUnit as spu', 'sss.SubscriptionSkuId', '=', 'spu.SubscriptionSkuId')
                ->joinSub(
                    DB::connection($this->sipConnection)
                        ->table('MicrosoftLicensingServicePlanReference')
                        ->select('GuId', 'Status', 'ProductDisplayName')
                        ->distinct(),
                    'mls',
                    'sss.SkuId',
                    '=',
                    'mls.GuId'
                )
                ->where([
                    ['sss.ClientId', '=', $clientId],
                    ['sss.WorkerId', '=', $workerId],
                    ['mls.Status', '=', ACTIVE],
                    ['sss.ItemTechId', '=', $itemTechId]
                ])
                ->groupBy('sss.SkuId', 'mls.ProductDisplayName');

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

            return ['query' => $query->toSql(), 'bindings' => $query->getBindings()];
        } catch (QueryException $e) {
            // Handle any database errors by throwing a custom exception
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Get Disabled Data
     *
     * Fetches disabled user data for a specific client and worker.
     * This includes the SKU ID, the number of disabled users, and the product display name.
     *
     * @param int $clientId  The ID of the client to filter data.
     * @param int $workerId  The ID of the worker to filter data.
     * @return \Illuminate\Support\Collection
     * @throws CustomException If the query fails.
     */
    public function getDisabledData(
        $clientId,
        $m365WorkerId,
        $entraWorkerId,
        $itemTechId,
        $subscriptionDropDownFilter,
        $rawQuery = false,
        $selectedColumns = [],
        $selectedColumnsAlias = []
    ) {
        try {
            $defaultColumns = [
                'uld.SkuId',
                DB::raw('COUNT(uld.SkuId) as `DisabledUsers`'),
                DB::raw(
                    '(SELECT DISTINCT mlsp.ProductDisplayName
                        FROM MicrosoftLicensingServicePlanReference AS mlsp
                        WHERE uld.SkuId = mlsp.GuId) AS `ProductDisplayName`'
                )
            ];

            $columns = $selectedColumns ?: $defaultColumns;
            $columnAlias = $selectedColumnsAlias ?: ['SkuId', 'DisabledUsers', 'ProductDisplayName'];
            $dropDownColumns = ['DisabledUsers' => $subscriptionDropDownFilter];

            // Base subquery
            $subQuery = DB::connection($this->sipConnection)
                ->table('SipEntraUser as eu')
                ->select($columns)
                ->join('SipUser as su', 'eu.userPrincipalName', '=', 'su.userPrincipalName')
                ->leftJoin('SipUserLicenseDetails as uld', 'uld.ProductUserId', '=', 'su.ProductUserId')
                ->where([
                    ['eu.WorkerId', '=', $entraWorkerId],
                    ['eu.ClientId', '=', $clientId],
                    ['su.ApiType', '=', self::APITYPE],
                    ['uld.WorkerId', '=', $m365WorkerId],
                    ['eu.accountEnabled', '=', 'false'],
                    ['eu.ItemTechId','=', $itemTechId]
                ])->groupBy('uld.SkuId');

            // Grouping if paginated (assumes intent to group by SkuId)
            if (empty($selectedColumns)) {
                $dropDownColumns = ['SkuId' => $subscriptionDropDownFilter];
            }

            // Wrap in subquery for aliasing and filtering
            $query = DB::connection($this->sipConnection)
                ->table(DB::raw('(' . $subQuery->toSql() . ') as sub'))
                ->mergeBindings($subQuery)
                ->select($columnAlias);

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

            return $rawQuery
                ? ['query' => $query->toSql(), 'bindings' => $query->getBindings()]
                : $query->get();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }


    /**
     * Get Inactive Data
     *
     * Fetches inactive Microsoft license data for a specific brand product, brand, client, and worker.
     * This includes the SKU ID, inactive count over 90 days, and the product display name.
     *
     * @param int   $brandProductId The brand product ID to filter data.
     * @param int   $brandId        The brand ID to filter data.
     * @param int   $clientId       The client ID to filter data.
     * @param int   $workerId       The worker ID used in subquery for license filtering.
     * @param int   $offSet         The offset for pagination.
     * @param int   $perPage        The number of records per page.
     * @param array $selectedColumns Optional list of columns to select. Defaults to predefined columns.
     *
     * @return \Illuminate\Support\Collection
     * @throws \App\Exceptions\CustomException If the query fails.
     */
    public function getInactiveData(
        $brandProductId,
        $brandId,
        $clientId,
        $workerId,
        $itemTechId,
        $subscriptionDropDownFilter,
        $rawQuery = false,
        $selectedColumns = []
    ) {
        try {
            // columns for drop down
            $dropDownColumns = ['SkuId' => $subscriptionDropDownFilter];
            $userReportViewSubquery = $this->userReportView(
                clientId: $clientId,
                subscriptionStatus : [ACTIVE],
                workerId: $workerId,
                itemTechId: $itemTechId
            )->toSql();
            $license = DB::table('MicrosoftLicensingServicePlanReference')
                ->distinct()
                ->selectRaw('ProductDisplayName, GuId')
                ->toSql();

            $defaultColumns = [
                'ur.SkuId',
                'ur.old_90days as Inactive',
                'a10.ProductDisplayName'
            ];

            $columns = !empty($selectedColumns) ? $selectedColumns : $defaultColumns;
            $selectClause = implode(', ', $columns);

            $subQuery = "
                (SELECT
                    {$selectClause}
                FROM ({$userReportViewSubquery}) AS ur
                LEFT JOIN {$this->apiDbName}.BrandProductMaster AS b
                    ON b.ProductId = ur.SkuId AND b.BrandId = {$brandId}
                LEFT JOIN ({$license}) AS a10
                    ON a10.GuId = ur.SkuId
                LEFT JOIN {$this->apiDbName}.ItemTech AS it
                    ON it.BrandProductId = b.BrandProductId
                    AND it.ClientId = ur.ClientId
                    AND it.ItemTechStatus = ?
                WHERE ur.BrandProductId = ?
                    AND ur.ClientId = ?
                GROUP BY ur.ClientId,
                         ur.BrandProductId,
                         a10.ProductDisplayName,
                         ur.SkuId,
                         ur.max_WorkerId_LicenseDetails,
                         ur.last_60days,
                         ur.last_90days,
                         ur.old_90days
                ) as ur
            ";

            $bindings = [
                $clientId,
                $itemTechId,
                $clientId,
                $workerId,
                $clientId,
                $this->microsoftData([ACTIVE]),
                ACTIVE,
                $brandProductId,
                $clientId
            ];

            $query = DB::connection('mysql_sip')
                ->table(DB::raw($subQuery))
                ->setBindings($bindings);

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

            return $rawQuery
                ? ['query' => $query->toSql(), 'bindings' => $query->getBindings()]
                : $query->get();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Get Item Tech IDs
     *
     * Retrieves the Item Tech IDs for a given list of SKU IDs.
     *
     * @param array $skuIds The SKU IDs to filter by.
     *
     * @return \Illuminate\Support\Collection
     * @throws \App\Exceptions\CustomException If the query fails.
     */
    public function getItemTechIdsBySkuIds($clientId, $skuIds)
    {
        try {
            return DB::connection($this->sipConnection)
                ->table(DB::raw("{$this->apiDbName}.BrandProductMaster AS bpm"))
                ->join(
                    DB::raw("{$this->apiDbName}.Brand AS br"),
                    'br.BrandId',
                    '=',
                    'bpm.BrandId'
                )
                ->join(
                    DB::raw("{$this->apiDbName}.ItemTech AS a3"),
                    'a3.BrandProductId',
                    '=',
                    'bpm.BrandProductId'
                )
                ->where('br.BrandName', 'Microsoft')
                ->where('a3.ItemTechStatus', 'ACTIVE')
                ->where('a3.ClientId', $clientId)
                ->whereIn('bpm.ProductId', $skuIds)
                ->pluck('a3.ItemTechId', 'bpm.ProductId')
                ->toArray();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Get Active Licenses
     *
     * Retrieves active Microsoft license information for a specific client and worker.
     * Includes SKU ID, total active (consumed) units, and the product display name.
     *
     * @param int $clientId The ID of the client to filter licenses.
     * @param int $workerId The ID of the worker to filter licenses.
     *
     * @return \Illuminate\Support\Collection
     * @throws \App\Exceptions\CustomException If the query fails.
     */
    public function getActiveLicensesSkuIds($clientId, $workerId, $itemTechId,  $subscriptionDropDownFilter)
    {
        try {
            $dropDownColumns = ['sss.SkuId' => $subscriptionDropDownFilter];

            $query = DB::connection($this->sipConnection)
                ->table('SipSubscriptionSku as sss')
                ->select(
                    'sss.SkuId',
                    DB::raw('SUM(sss.ConsumedUnits) as Active'),
                    'mls.ProductDisplayName'
                )
                ->join(
                    'SipPrepaidUnit as spu',
                    'sss.SubscriptionSkuId',
                    '=',
                    'spu.SubscriptionSkuId'
                )
                ->joinSub(
                    DB::connection($this->sipConnection)
                        ->table('MicrosoftLicensingServicePlanReference')
                        ->select('GuId', 'Status', 'ProductDisplayName')
                        ->distinct(),
                    'mls',
                    'sss.SkuId',
                    '=',
                    'mls.GuId'
                )
                ->where([
                    ['sss.ClientId', '=', $clientId],
                    ['sss.WorkerId', '=', $workerId],
                    ['sss.ItemTechId', '=', $itemTechId],
                    ['mls.Status', '=', ACTIVE]
                ])
                ->groupBy('sss.SkuId', 'mls.ProductDisplayName', 'spu.SubscriptionSkuId');

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

            return $query->get();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Get Active Licenses Quantity
     *
     * Retrieves the total quantity of active licenses for a specific client and worker.
     *
     * @param int $clientId The ID of the client to filter licenses.
     * @param int $workerId The ID of the worker to filter licenses.
     *
     * @return int
     * @throws \App\Exceptions\CustomException If the query fails.
     */
    public function getActiveLicensesQtyByFilter($clientId, $workerId, $itemTechId, $subscriptionDropDownFilter)
    {
        try {
            $dropDownColumns = ['SkuId' => $subscriptionDropDownFilter];
            $query = DB::connection($this->sipConnection)
                ->table('SipSubscriptionSku')
                ->select('SkuId', DB::raw('SUM(ConsumedUnits) as ConsumedUnits'))
                ->where([
                    ['ClientId', '=', $clientId],
                    ['WorkerId', '=', $workerId],
                    ['ItemTechId', '=', $itemTechId]
                ]);

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

            return $query->groupBy('SkuId')->get()->pluck('ConsumedUnits', 'SkuId')->toArray();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Get Unassigned Licenses
     *
     * Retrieves unassigned Microsoft license information for a specific client and worker.
     * Includes SKU ID, total unassigned units, and the product display name.
     *
     * @param int $clientId The ID of the client to filter licenses.
     * @param int $workerId The ID of the worker to filter licenses.
     *
     * @return \Illuminate\Support\Collection
     * @throws \App\Exceptions\CustomException If the query fails.
     */
    public function getUnassignedLicensesSkuIds($clientId, $workerId, $itemTechId, $subscriptionDropDownFilter)
    {
        try {
            $dropDownColumns = ['sss.SkuId' => $subscriptionDropDownFilter];
            $query = DB::connection($this->sipConnection)
                ->table('SipSubscriptionSku as sss')
                ->select(
                    'sss.SkuId',
                    DB::raw(
                        '(SUM(spu.Enabled) - SUM(sss.ConsumedUnits)) as Unassigned'
                    ),
                    'mls.ProductDisplayName'
                )
                ->join(
                    'SipPrepaidUnit as spu',
                    'sss.SubscriptionSkuId',
                    '=',
                    'spu.SubscriptionSkuId'
                )
                ->joinSub(
                    DB::connection($this->sipConnection)
                        ->table('MicrosoftLicensingServicePlanReference')
                        ->select('GuId', 'Status', 'ProductDisplayName')
                        ->distinct(),
                    'mls',
                    'sss.SkuId',
                    '=',
                    'mls.GuId'
                )
                ->where([
                    ['sss.ClientId', '=', $clientId],
                    ['sss.WorkerId', '=', $workerId],
                    ['mls.Status', '=', ACTIVE],
                    ['sss.ItemTechId', '=', $itemTechId]
                ])
                ->groupBy(
                    'spu.SubscriptionSkuId',
                    'sss.SkuId',
                    'mls.ProductDisplayName'
                );

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

            return $query->get();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Get Unassigned Licenses Quantity
     *
     * Retrieves the total quantity of unassigned licenses for a specific client and worker.
     *
     * @param int $clientId The ID of the client to filter licenses.
     * @param int $workerId The ID of the worker to filter licenses.
     *
     * @return int
     * @throws \App\Exceptions\CustomException If the query fails.
     */
    public function getUnassignedLicensesQtyByFilter($clientId, $workerId, $itemTechId, $subscriptionDropDownFilter)
    {
        try {
            $dropDownColumns = ['sss.SkuId' => $subscriptionDropDownFilter];
            $query = DB::connection($this->sipConnection)
                ->table('SipSubscriptionSku as sss')
                ->join(
                    'SipPrepaidUnit as spu',
                    'sss.SubscriptionSkuId',
                    '=',
                    'spu.SubscriptionSkuId'
                )
                ->joinSub(
                    DB::connection($this->sipConnection)
                        ->table('MicrosoftLicensingServicePlanReference')
                        ->select('GuId', 'Status')
                        ->distinct(),
                    'mls',
                    'sss.SkuId',
                    '=',
                    'mls.GuId'
                )
                ->where([
                    ['sss.ClientId', '=', $clientId],
                    ['sss.WorkerId', '=', $workerId],
                    ['mls.Status', '=', ACTIVE],
                    ['sss.ItemTechId', '=', $itemTechId]
                ]);

            $query = $this->applyDropDownFilter($query, $dropDownColumns);

            return $query->selectRaw(
                "sss.SkuId as SkuId, GREATEST(SUM(spu.Enabled) - SUM(sss.ConsumedUnits), 0) AS Unassigned"
            )->groupBy('sss.SkuId')
                ->get()->pluck('Unassigned', 'SkuId')->toArray();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Get Enabled Licenses
     *
     * Retrieves the skuIds of Enabled licenses for a specific client and worker.
     *
     * @param int $clientId The ID of the client to filter licenses.
     * @param int $workerId The ID of the worker to filter licenses.
     *
     * @return int
     * @throws \App\Exceptions\CustomException If the query fails.
     */
    public function getEnabledLicensesSkuIds($clientId, $workerId, $subscriptionDropDownFilter)
    {
        try {
            $dropDownColumns = ['sss.SkuId' => $subscriptionDropDownFilter];

            $query = DB::connection($this->sipConnection)
                ->table('SipSubscriptionSku as sss')
                ->select(
                    'sss.SkuId',
                    DB::raw('SUM(spu.Enabled) as Enabled'),
                    'mls.ProductDisplayName'
                )
                ->join(
                    'SipPrepaidUnit as spu',
                    'sss.SubscriptionSkuId',
                    '=',
                    'spu.SubscriptionSkuId'
                )
                ->joinSub(
                    DB::connection($this->sipConnection)
                        ->table('MicrosoftLicensingServicePlanReference')
                        ->select('GuId', 'Status', 'ProductDisplayName')
                        ->distinct(),
                    'mls',
                    'sss.SkuId',
                    '=',
                    'mls.GuId'
                )
                ->where([
                    ['sss.ClientId', '=', $clientId],
                    ['sss.WorkerId', '=', $workerId]
                ])
                ->where('mls.Status', ACTIVE)
                ->havingRaw('SUM(spu.Enabled) > 0')
                ->groupBy('spu.SubscriptionSkuId', 'sss.SkuId', 'mls.ProductDisplayName');
            $query = $this->applyDropDownFilter($query, $dropDownColumns);
            return $query->get();
        } catch (QueryException $e) {
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }
}
