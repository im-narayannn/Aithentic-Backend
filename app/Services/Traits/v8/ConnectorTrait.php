<?php

namespace App\Services\Traits\v8;

use App\Models\Technology\ItemTech;
use Exception;
use Illuminate\Support\Facades\DB;
use App\Models\Technology\TechGroupTechTypeLink;
use App\Models\Technology\TechGroupTypeTechAttrbuteLink;
use App\Models\Technology\TechTypeTechAttributeLink;
use App\Models\User\User;
use App\Services\v8\Technology;
use App\Models\LocationType;
use App\Exceptions\CustomException;
use App\Events\v8\ProductDataQueuedEvent;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Database\QueryException;
use App\Models\DataSource;
use App\Rules\MicrosoftSubscriptionType;

trait ConnectorTrait {
    /**
     * connection name for sip database to distinguish database and user
     */
    protected $connection = 'mysql_sip';

    protected $brandName = 'Microsoft';

    protected $brandId = 15;

    const SUBSCRIPTIONSKU_ALIAS ='SipSubscriptionSku as s1';
    const BRANDPRODUCTMASTER_ALIAS = '.BrandProductMaster as b1';
    const BRAND_ALIAS = '.Brand as b2';
    const ITEMTECH_ALIAS = '.ItemTech as i1';
    public function __construct() {
        $this->apiDbName = config('database.connections.mysql.database');
    }

    // function to retreive service now asset list
    public function serviceNowListing($req) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $brandProductId = DB::table('BrandProductMaster')
                ->where('ProductId', PRODUCT_SNOW)
                ->first()->BrandProductId;
            $worker = DB::connection($this->connection)->table('SipWorker')
                ->where([
                    'BrandProductId' => $brandProductId,
                    'ClientId' => $clientId,
                    'Status' => COMPLETED
                ])->orderByDesc('WorkerId')->first();
            return DB::connection($this->connection)
                ->table('SipSnowCmdbCi as a1')
                ->select([
                    'SipSnowCoreCompany_2.name as manufacturer',
                    'a1.name as Product_Name',
                    'a1.modelNumber as model_number',
                    'SipSnowCmdbModel.sysId as Model_ID',
                    'a1.shortDescription as short_description',
                    'SipSnowCoreCompany_1.name as Vendor',
                    'SipSnowCoreCompany.name as Company',
                    'SipSnowCmnLocation.name as Location',
                    'a1.businessUnit as business_unit',
                    'SipSnowCmnDepartment.name as Department',
                    'SipSnowCmdbModel.displayName as CMdb_Display_Name'
                ])
                ->leftJoin('SipIntegrationClient as a2', function ($q) {
                    $q->on('a2.ClientId', 'a1.clientId')
                        ->on('a2.BrandProductId', 'a1.brandProductId');
                })
                ->leftJoin('SipSnowCmnCostCenter', function($q) {
                    $q->on('a1.costCenterValue', 'SipSnowCmnCostCenter.sysId')
                        ->on('a1.clientId', 'SipSnowCmnCostCenter.ClientId')
                        ->on('a1.workerId', 'SipSnowCmnCostCenter.WorkerId')
                        ->on('a1.itemTechId', 'SipSnowCmnCostCenter.ItemTechId');
                })
                ->leftJoin('SipSnowCmnDepartment', function($q) {
                    $q->on('a1.departmentValue', 'SipSnowCmnDepartment.sysId')
                        ->on('a1.clientId', 'SipSnowCmnDepartment.ClientId')
                        ->on('a1.workerId', 'SipSnowCmnDepartment.WorkerId')
                        ->on('a1.itemTechId', 'SipSnowCmnDepartment.ItemTechId');
                })
                ->leftJoin('SipSnowCmdbModel', function($q) {
                    $q->on('a1.modelValue', 'SipSnowCmdbModel.sysId')
                        ->on('a1.clientId', 'SipSnowCmdbModel.ClientId')
                        ->on('a1.workerId', 'SipSnowCmdbModel.WorkerId')
                        ->on('a1.itemTechId', 'SipSnowCmdbModel.ItemTechId');
                })
                ->leftJoin('SipSnowCoreCompany', function($q) {
                    $q->on('a1.companyValue', 'SipSnowCoreCompany.sysId')
                        ->on('a1.clientId', 'SipSnowCoreCompany.ClientId')
                        ->on('a1.workerId', 'SipSnowCoreCompany.WorkerId')
                        ->on('a1.itemTechId', 'SipSnowCoreCompany.ItemTechId');

                })
                ->leftJoin('SipSnowCoreCompany as SipSnowCoreCompany_1', function($q) {
                    $q->on('a1.vendorValue', 'SipSnowCoreCompany_1.sysId')
                        ->on('a1.clientId', 'SipSnowCoreCompany_1.ClientId')
                        ->on('a1.workerId', 'SipSnowCoreCompany_1.WorkerId')
                        ->on('a1.itemTechId', 'SipSnowCoreCompany_1.ItemTechId');
                })
                ->leftJoin('SipSnowCoreCompany as SipSnowCoreCompany_2', function($q) {
                    $q->on('a1.manufacturerValue', 'SipSnowCoreCompany_2.sysId')
                        ->on('a1.clientId', 'SipSnowCoreCompany_2.ClientId')
                        ->on('a1.workerId', 'SipSnowCoreCompany_2.WorkerId')
                        ->on('a1.itemTechId', 'SipSnowCoreCompany_2.ItemTechId');
                })
                ->leftJoin('SipSnowUserGroup', function($q) {
                    $q->on('a1.supportGroupValue', 'SipSnowUserGroup.sysId')
                        ->on('a1.clientId', 'SipSnowUserGroup.ClientId')
                        ->on('a1.workerId', 'SipSnowUserGroup.WorkerId')
                        ->on('a1.itemTechId', 'SipSnowUserGroup.ItemTechId');
                })
                ->leftJoin('SipSnowAlmAsset', function($q) {
                    $q->on('a1.assetValue', 'SipSnowAlmAsset.sysId')
                        ->on('a1.clientId', 'SipSnowAlmAsset.ClientId')
                        ->on('a1.workerId', 'SipSnowAlmAsset.WorkerId')
                        ->on('a1.itemTechId', 'SipSnowAlmAsset.ItemTechId');
                })
                ->leftJoin('SipSnowCmnLocation', function($q) {
                    $q->on('a1.locationValue', 'SipSnowCmnLocation.sysId')
                        ->on('a1.clientId', 'SipSnowCmnLocation.ClientId')
                        ->on('a1.workerId', 'SipSnowCmnLocation.WorkerId')
                        ->on('a1.itemTechId', 'SipSnowCmnLocation.ItemTechId');
                })
                ->leftJoin('SipSnowCmnCostCenter as SipSnowCmnCostCenter_1', function($q) {
                    $q->on('a1.costCenterValue', 'SipSnowCmnCostCenter_1.sysId')
                        ->on('a1.clientId', 'SipSnowCmnCostCenter_1.ClientId')
                        ->on('a1.workerId', 'SipSnowCmnCostCenter_1.WorkerId')
                        ->on('a1.itemTechId', 'SipSnowCmnCostCenter_1.ItemTechId');
                })
                ->where([
                    'a1.clientId' => $clientId
                ])
                ->when($worker,
                    fn($q) => $q->where([
                        'a1.workerId' => $worker->WorkerId,
                        'a1.itemTechId' => $worker->ItemTechId
                    ])
                )->where('ProductTenantId', '<>', '')
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11')
                ->orderBy('SipSnowCmdbModel.displayName')
                ->paginate($req->PerPage);
        } catch (\Exception $e) {
           throw new CustomException($e->getMessage());
        }
    }

    public function findMicrosoftWorker($clientId, $itemTechId)
    {
        try {
            $brand = DB::table('Brand')->where('BrandName', $this->brandName)->first();
            $brandProductId = DB::table('BrandProductMaster')
                ->where([
                    'ProductId' => PRODUCT_M365,
                    'BrandId' => $brand->BrandId
                ])
                ->first()->BrandProductId;
            return DB::connection($this->connection)
                ->table('SipWorker')
                ->selectRaw('ifnull(max(WorkerId), 0) as WorkerId')
                ->where([
                    'BrandProductId' => $brandProductId,
                    'ClientId' => $clientId,
                    'Status' => COMPLETED,
                    'ItemTechId' => $itemTechId
                ])->first();
        } catch (\Exception $e) {
           throw new CustomException($e->getMessage());
        }
    }

    /**
     *  this function is a conversion of v_sipClientTenant
     */
    public function sipClientTenant($clientId, $connectorName = null, $searchInput = null) {
        try {
            return DB::connection($this->connection)->table('SipIntegrationClient as a1')
                ->leftJoin('SipWorker as a2', function ($join) {
                    $join->on('a1.ItemTechId', '=', 'a2.ItemTechId');
                })
                ->leftJoin($this->apiDbName . '.UserClientLink as a3', 'a3.ClientId', '=', 'a1.ClientId')
                ->leftJoin($this->apiDbName . '.Client as a6', 'a6.ClientId', '=', 'a3.ClientId')
                ->leftJoin('SipIntegrationProduct as a4', 'a4.BrandProductId', '=', 'a1.BrandProductId')
                ->leftJoin($this->apiDbName . '.ItemTech as a5', function ($join) {
                    $join->on('a5.ItemTechId', '=', 'a1.ItemTechId')
                        ->where('a5.ItemTechStatus', '<>', 'Deleted');
                })
                ->leftJoin(
                    $this->apiDbName .
                        '.BrandProductMaster as a7',
                    'a7.BrandProductId',
                    '=',
                    'a1.BrandProductId'
                )
                ->leftJoin($this->apiDbName . '.Brand as b1', 'b1.BrandId', '=', 'a7.BrandId')
                ->whereNotNull('a4.SchedulerGroup')
                ->where(
                    fn($q) =>
                    $q->where(
                        'a2.WorkerId',
                        DB::raw('(select MAX(WorkerId) from SipWorker where ItemTechId = a1.ItemTechId)')
                    )->where('a1.ClientId', $clientId)
                        ->when($connectorName, fn($q) => $q->where('ProductId', $connectorName))
                        ->when(
                            $searchInput,
                            fn($q) => $q->where('ProductId', 'like', "%{$searchInput}%")
                        )
                )->orWhere(
                    fn($q) =>
                    $q->whereNull('a2.WorkerId')->where('a1.ClientId', $clientId)
                        ->when($connectorName, fn($q) => $q->where('ProductId', $connectorName))
                        ->when(
                            $searchInput,
                            fn($q) => $q->where('ProductId', 'like', "%{$searchInput}%")
                        )
                )->select([
                    DB::raw('a1.IntegrationClientId AS IntegrationClientId'),
                    'a7.ProductId AS ProductId',
                    'b1.BrandName AS BrandName',
                    'b1.BrandId AS BrandId',
                    DB::raw('CASE WHEN a1.ProductTenantId = "" THEN NULL ELSE a1.CreatedAt END AS CreatedAt'),
                    DB::raw('a2.EndTime AS LastRun'),
                    'a1.ProductTenantId AS ProductTenantId',
                    DB::raw('a2.Status AS RunStatus'),
                    DB::raw('a2.StartTime AS StartTime'),
                    DB::raw('CASE WHEN a1.ProductTenantId = "" THEN NULL ELSE a1.Status END AS ConnectionStatus'),
                    'a1.CreatedBy AS CreatedBy',
                    'a1.ScheduleName AS ScheduleName',
                    'a1.OnDemandSchedule AS OnDemandScheduleName',
                    'a4.SchedulerGroup AS SchedulerGroup',
                    DB::raw('NULL AS Schedule'),
                    DB::raw('NULL AS NextRunDate'),
                    DB::raw('NULL AS TokenExpiry'),
                    'a1.ClientId AS ClientId',
                    'a6.ClientStatus AS ClientStatus',
                    'a1.ItemTechId AS ItemTechId',
                    'a5.AssetId AS AssetId',
                    'a4.BrandProductId AS BrandProductId',
                    'a1.OrganisationName'
                ])->groupBy([
                    'a1.IntegrationClientId',
                    'a7.ProductId',
                    'b1.BrandName',
                    'b1.BrandId',
                    'a2.EndTime',
                    'a1.ProductTenantId',
                    'a2.Status',
                    'a2.StartTime',
                    'a1.Status',
                    'a1.CreatedBy',
                    'a1.ScheduleName',
                    'a1.OnDemandSchedule',
                    'a4.SchedulerGroup',
                    'a1.ClientId',
                    'a6.ClientStatus',
                    'a4.BrandProductId',
                    'a1.CreatedAt',
                    'a1.ItemTechId',
                    'a5.AssetId',
                    'a1.OrganisationName'
                ]);
        } catch (\Exception $e) {
           throw new CustomException($e->getMessage());
        }
    }

    public function productReportTrait($brandProductId, $itemTechId, $subscriptionType, $sort, $exportParam = []) {
        try {
            $clientId = !empty($exportParam) ? $exportParam['ClientId'] : auth('api')->user()->userClientLink->ClientId;

            $subscriptionStatus = $subscriptionType === MicrosoftSubscriptionType::PAID
                ? [ACTIVE, INACTIVE]
                : [INACTIVE];

            // Create placeholders for the IN clause
            $statusPlaceholders = implode(',', array_fill(0, count($subscriptionStatus), '?'));

            $license = DB::table('MicrosoftLicensingServicePlanReference')
                ->distinct()
                ->selectRaw('ProductDisplayName, GuId, Status')
                ->toSql();

            $workerId = $this->findMicrosoftWorker(
                clientId: $clientId,
                itemTechId: $itemTechId
            )?->WorkerId;

            $userReportViewSubquery = $this->userReportView(
                clientId: $clientId,
                subscriptionStatus: $subscriptionStatus,
                workerId: $workerId,
                itemTechId: $itemTechId
            )->toSql();

            $baseQuery = DB::connection($this->connection)->table(DB::raw("
            (SELECT
                a2.ClientId,
                a9.BrandProductId,
                a2.SkuId,
                a1.Enabled,
                a1.Suspended,
                a1.Warning,
                a10.ProductDisplayName as SkuPartNumber,
                GROUP_CONCAT(DISTINCT a3.ItemTechId) AS ItemTechId,
                GROUP_CONCAT(DISTINCT a3.AssetId) AS AssetId,
                GROUP_CONCAT(DISTINCT a5.BudgetPaymentValue) AS BudgetPayment,
                GROUP_CONCAT(DISTINCT a6.CostTypeName) AS CostType,
                GROUP_CONCAT(DISTINCT a7.PaymentTypeName) AS PaymentType,
                GROUP_CONCAT(DISTINCT a8.PaymentPeriodName) AS PaymentPeriod,
                ROUND(
                    (ur.old_90days / (ur.last_60days + ur.last_90days + ur.old_90days)) * 100,
                    2
                ) AS inactive_percentage,
                a10.Status as SubscriptionStatus
            FROM SipPrepaidUnit AS a1
            JOIN SipSubscriptionSku AS a2 ON a1.SubscriptionSkuId = a2.SubscriptionSkuId
            LEFT JOIN {$this->apiDbName}.BrandProductMaster AS a9 ON a2.SkuId = a9.ProductId AND a9.BrandId = {$this->brandId}
            LEFT JOIN ($license) AS a10 ON a10.GuId = a2.SkuId
            LEFT JOIN {$this->apiDbName}.ItemTech AS a3 ON a2.ClientId = a3.ClientId
                AND a3.BrandProductId = a9.BrandProductId
                AND a3.ItemTechStatus = 'ACTIVE'
            LEFT JOIN {$this->apiDbName}.TechCostItemTechLink AS a4 ON a4.ItemTechId = a3.ItemTechId
            LEFT JOIN {$this->apiDbName}.TechCost AS a5 ON a4.TechCostId = a5.TechCostId
            LEFT JOIN {$this->apiDbName}.CostType AS a6 ON a5.CostTypeId = a6.CostTypeId
            LEFT JOIN {$this->apiDbName}.PaymentType AS a7 ON a5.PaymentTypeId = a7.PaymentTypeId
            LEFT JOIN {$this->apiDbName}.PaymentPeriod AS a8 ON a5.PaymentPeriodId = a8.PaymentPeriodId
            LEFT JOIN (
                $userReportViewSubquery
            ) AS ur ON ur.ClientId = a2.ClientId
                AND ur.BrandProductId = a9.BrandProductId
                AND ur.SkuId = a2.SkuId
            WHERE
                a2.BrandProductId = ?
                AND a2.ClientId = ?
                AND a2.SkuId in (select GuId from MicrosoftLicensingServicePlanReference  WHERE Status IN ($statusPlaceholders))
                AND a2.WorkerId = ".$workerId. "
            GROUP BY
                a2.ClientId,
                a9.BrandProductId,
                a2.SkuId,
                a10.ProductDisplayName,
                a1.Enabled,
                a1.Suspended,
                a1.Warning,
                ur.last_60days,
                ur.last_90days,
                ur.old_90days,
                a10.Status
        ) as base_query"))
                ->setBindings([
                    $clientId,
                    $itemTechId,
                    $clientId,
                    $workerId,
                    $clientId,
                    $this->microsoftData($subscriptionStatus),
                    $brandProductId,
                    $clientId,
                    ...$subscriptionStatus
                ]);

            // Apply subscription type filter
            $query = $this->applySubscriptionTypeFilter(
                query : $baseQuery,
                subscriptionType : $subscriptionType,
            );

            if (!empty($exportParam)) {
                return $query->orderBy($sort['Column'], $sort['Value'])
                    ->limit($exportParam['limit'])
                    ->offset($exportParam['offset'])
                    ->get();
            } else {
                return $query->orderBy($sort['Column'], $sort['Value'])
                    ->paginate(DEFAULT_PAGE_SIZE);
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public function userReportTrait($brandProductId, $itemTechId , $subscriptionType,  $sort, $exportParam = []) {
        try {
            $subscriptionStatus = $subscriptionType === MicrosoftSubscriptionType::PAID
                ? [ACTIVE, INACTIVE]
                : [INACTIVE];

            $clientId = !empty($exportParam) ? $exportParam['ClientId'] : auth('api')->user()->userClientLink->ClientId;

            $workerId = $this->findMicrosoftWorker(
                clientId : $clientId,
                itemTechId : $itemTechId)?->WorkerId;

            $userReportViewSubquery = $this->userReportView(
                clientId : $clientId,
                subscriptionStatus : $subscriptionStatus,
                workerId : $workerId,
                itemTechId : $itemTechId
            )->toSql();



            $license = DB::table('MicrosoftLicensingServicePlanReference')
                ->distinct()
                ->selectRaw('ProductDisplayName, GuId, Status')
                ->toSql();

            $baseQuery = "
                (SELECT
                    ur.ClientId,
                    ur.BrandProductId,
                    ur.SkuId,
                    ur.max_WorkerId_LicenseDetails,
                    ur.last_60days,
                    ur.last_90days,
                    ur.old_90days,
                    (ur.last_60days + ur.last_90days + ur.old_90days) AS Total,
                    GROUP_CONCAT(distinct(it.ItemTechId)) AS ItemTechId,
                    GROUP_CONCAT(distinct(it.AssetId)) AS AssetId,
                    a10.ProductDisplayName as SkuPartNumber,
                    GROUP_CONCAT(DISTINCT a5.BudgetPaymentValue) AS BudgetPayment,
                    a10.Status as SubscriptionStatus
                FROM ({$userReportViewSubquery}) AS ur
                LEFT JOIN {$this->apiDbName}.BrandProductMaster AS b ON b.ProductId = ur.SkuId and b.BrandId = {$this->brandId}
                LEFT JOIN ($license) AS a10 ON a10.GuId = ur.SkuId
                LEFT JOIN {$this->apiDbName}.ItemTech AS it ON it.BrandProductId = b.BrandProductId
                    AND it.ClientId = ur.ClientId
                    AND it.ItemTechStatus = ?
                LEFT JOIN {$this->apiDbName}.TechCostItemTechLink AS a4 ON a4.ItemTechId = it.ItemTechId
                LEFT JOIN {$this->apiDbName}.TechCost AS a5 ON a4.TechCostId = a5.TechCostId
                WHERE
                    ur.BrandProductId = ?
                    AND ur.ClientId = ?
                GROUP BY
                    ur.ClientId,
                    ur.BrandProductId,
                    a10.ProductDisplayName,
                    ur.SkuId,
                    ur.max_WorkerId_LicenseDetails,
                    ur.last_60days,
                    ur.last_90days,
                    ur.old_90days,
                    a10.Status) as ur
            ";

            // Bindings for positional parameters
            $bindings = [
                $clientId,
                $itemTechId,
                $clientId,
                $workerId,
                $clientId,
                $this->microsoftData($subscriptionStatus),
                ACTIVE,
                $brandProductId,
                $clientId
            ];

            $query = DB::connection($this->connection)
                ->table(DB::raw($baseQuery))
                ->setBindings($bindings)
                ->orderByRaw($sort['Column'] . ' ' . $sort['Value']);

            if (!empty($exportParam)) {
                // Apply subscription type filter
                return $this->applySubscriptionTypeFilter(
                    query: $query,
                    subscriptionType: $subscriptionType,
                )
                ->limit($exportParam['limit'])
                ->offset($exportParam['offset'])
                ->get();
            } else {
                // Apply subscription type filter
                return $this->applySubscriptionTypeFilter(
                    query: $query,
                    subscriptionType: $subscriptionType,
                )->get();
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private function brandReportQuery($subscriptionStatus, $workerId, $clientId, $itemTechId) {
        try {
            $subquery = $this->userReportView(
                clientId : $clientId,
                subscriptionStatus : $subscriptionStatus,
                workerId : $workerId,
                itemTechId : $itemTechId
            )->toSql();

            $sql = "
                SELECT
                    ClientId,
                    BrandProductId,
                    ((SUM(last_60days) + SUM(last_90days)) + SUM(old_90days)) AS sum_total_last_90days,
                    SUM(old_90days) AS sum_old_90days
                FROM
                    ({$subquery}) AS v_user_report
                GROUP BY
                    ClientId,
                    BrandProductId
            ";

            $budgetPaymentSubquery = DB::table($this->apiDbName . '.TechCost as t')
                ->select(DB::raw('SUM(DISTINCT t.BudgetPaymentValue)'))
                ->whereColumn('t.ClientId', 'a2.ClientId')
                ->whereColumn('t.TechCostId', 'a6.TechCostId');

            $actualPaymentSubquery = DB::table($this->apiDbName . '.TechCost as t')
                ->select(DB::raw('SUM(DISTINCT t.LastActualPaymentValue)'))
                ->whereColumn('t.ClientId', 'a2.ClientId')
                ->whereColumn('t.TechCostId', 'a6.TechCostId');

            $finalQuery = DB::connection($this->connection)
                ->table($this->apiDbName . '.BrandProductMaster as a1')
                ->join('SipIntegrationClient as a3', function ($join) {
                    $join->on('a3.BrandProductId', '=', 'a1.BrandProductId')
                        ->where([
                            ['a3.ProductTenantId', '<>', ''],
                            ['a3.Status', '=', ACTIVE],
                        ]);
                })
                ->leftJoin('SipSubscriptionSku as a9', function ($join) {
                    $join->on('a9.BrandProductId', '=', 'a3.BrandProductId')
                        ->on('a9.ClientId', '=', 'a3.ClientId')
                        ->on('a9.ItemTechId', '=', 'a3.ItemTechId');
                })
                ->leftJoin('SipPrepaidUnit as a10', 'a10.SubscriptionSkuId', '=', 'a9.SubscriptionSkuId')
                ->leftJoin($this->apiDbName . '.ItemTech as a4', function ($join) {
                    $join->on('a4.BrandProductId', '=', 'a3.BrandProductId')
                        ->on('a4.ClientId', '=', 'a3.ClientId');
                })
                ->leftJoin($this->apiDbName . '.Brand as a7', 'a7.BrandId', '=', 'a4.BrandId')
                ->leftJoin('SipWorker as a2', function ($join) {
                    $join->on('a2.BrandProductId', '=', 'a4.BrandProductId')
                        ->on('a2.ClientId', '=', 'a4.ClientId');
                })
                ->leftJoin($this->apiDbName . '.TechCostItemTechLink as a5', 'a5.ItemTechId', '=', 'a4.ItemTechId')
                ->leftJoin($this->apiDbName . '.TechCost as a6', 'a6.TechCostId', '=', 'a5.TechCostId')
                ->leftJoin($this->apiDbName . '.PaymentPeriod as a8', 'a8.PaymentPeriodId', '=', 'a6.PaymentPeriodId')
                ->whereIn('a9.SkuId', function ($query) use ($subscriptionStatus) {
                    $query->select('GuId')
                        ->distinct()
                        ->from('MicrosoftLicensingServicePlanReference')
                        ->whereIn('Status', $subscriptionStatus);
                })
                ->where('a2.WorkerId', function ($query) {
                    $query->selectRaw('Max(WorkerId) as WorkerId')
                        ->from('SipWorker')
                         ->where('Status', COMPLETED)
                        ->whereColumn('ItemTechId', 'a4.ItemTechId');
                })
                ->whereColumn('a2.WorkerId', 'a9.WorkerId')
                ->where('a4.ClientId', $clientId)
                ->select(
                    'a1.BrandProductId as BrandProductId',
                    'a7.BrandName as Brand',
                    'a1.ProductId as Subscription',
                    DB::raw('MAX(a2.EndTime) as LastRefresh'),
                    'a3.ProductTenantId as Account',
                    DB::raw('(' . $budgetPaymentSubquery->toSql() . ') as BudgetPaymentValue'),
                    DB::raw('(' . $actualPaymentSubquery->toSql() . ') as ActualPaymentValue'),
                    DB::raw('SUM(a10.Enabled) as Enabled'),
                    DB::raw('SUM(a10.Suspended) as Suspended'),
                    DB::raw('SUM(a10.Warning) as Warning'),
                    'a8.PaymentPeriodName as PaymentPeriodName',
                    'a1.ProductId as ProductId',
                    'a7.BrandId as BrandId',
                    'a4.ClientId as TechClientId',
                    'a4.ItemTechId as ItemTechId',
                    'a6.TechCostId as TechCostId',
                    'a3.ClientId as SipClientId',
                    'a4.AssetId as AssetId'
                )
                ->where('a7.BrandName', $this->brandName)
                ->where('a7.BrandStatus', ACTIVE)
                ->where('a1.ProductId', PRODUCT_M365)
                ->where('a4.ItemTechStatus', ACTIVE)
                ->groupBy(
                    'a1.BrandProductId',
                    'a7.BrandName',
                    'a1.ProductId',
                    'a3.ProductTenantId',
                    'a8.PaymentPeriodName',
                    'a1.ProductId',
                    'a7.BrandId',
                    'a4.ClientId',
                    'a4.ItemTechId',
                    'a6.TechCostId',
                    'a3.ClientId',
                    'a4.AssetId'
                );
            return [$finalQuery, $sql];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public function brandReportTrait($user, $itemTechId, $subscriptionStatus) {
        try {
            $clientId = $user->userClientLink->ClientId;

            $workerId = $this->findMicrosoftWorker(
                clientId : $clientId,
                itemTechId : $itemTechId)?->WorkerId;

            $result = $this->brandReportQuery(
                subscriptionStatus : $subscriptionStatus,
                workerId : $workerId,
                clientId : $clientId,
                itemTechId : $itemTechId
            );

            return DB::connection($this->connection)->table(DB::raw('(' . $result[0]->toSql() . ') as a1'))
                ->leftJoinSub($result[1], 'a2', function ($join) {
                    $join->on('a2.ClientId', '=', 'a1.TechClientId')
                        ->on('a2.ClientId', '=', 'a1.SipClientId')
                        ->on('a2.BrandProductId', '=', 'a1.BrandProductId');
                })
                ->select(
                    'a1.BrandProductId AS BrandProductId',
                    'a1.Brand AS Brand',
                    'a1.Subscription AS Subscription',
                    'a1.LastRefresh AS LastRefresh',
                    'a1.Account AS Account',
                    'a1.BudgetPaymentValue AS BudgetPayment',
                    'a1.ActualPaymentValue AS ActualPayment',
                    'a1.Enabled AS Enabled',
                    'a1.Suspended AS Suspended',
                    'a1.Warning AS Warning',
                    'a1.PaymentPeriodName AS PaymentPeriodName',
                    'a1.ProductId AS ProductId',
                    'a1.BrandId AS BrandId',
                    'a1.ItemTechId AS ItemTechId',
                    'a1.TechClientId AS TechClientId',
                    'a1.SipClientId AS SipClientId',
                    'a2.sum_total_last_90days AS sum_total_last_90days',
                    'a2.sum_old_90days AS sum_old_90days',
                    DB::raw('group_concat(distinct a1.AssetId) as AssetId')
                )
                ->where([
                    'a1.TechClientId' => $clientId,
                    'a1.SipClientId' => $clientId,
                    'a1.ItemTechId' => $itemTechId
                ])->setBindings([
                    '',
                    ACTIVE,
                    $subscriptionStatus,
                    COMPLETED,
                    $clientId,
                    $this->brandName,
                    ACTIVE,
                    PRODUCT_M365,
                    ACTIVE,
                    $clientId,
                    $itemTechId,
                    $clientId,
                    $workerId,
                    $clientId,
                    $this->microsoftData($subscriptionStatus),
                    $clientId,
                    $clientId,
                    $itemTechId
                ])->groupBy(
                    'a1.BrandProductId',
                    'a1.Brand',
                    'a1.Subscription',
                    'a1.LastRefresh',
                    'a1.Account',
                    'a1.BudgetPaymentValue',
                    'a1.ActualPaymentValue',
                    'a1.Enabled',
                    'a1.Suspended',
                    'a1.Warning',
                    'a1.PaymentPeriodName',
                    'a1.ProductId',
                    'a1.BrandId',
                    'a1.ItemTechId',
                    'a1.TechClientId',
                    'a1.SipClientId',
                    'a2.ClientId',
                    'a2.BrandProductId',
                    'a2.sum_total_last_90days',
                    'a2.sum_old_90days'
                )->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public function nonCreatedM365Products($clientId, $itemTechId =  null) {
        try {
            $deletedProducts = DB::connection($this->connection)
                ->table(self::SUBSCRIPTIONSKU_ALIAS)
                ->join($this->apiDbName . self::BRANDPRODUCTMASTER_ALIAS, 'b1.ProductId', 's1.SkuId')
                ->join($this->apiDbName . self::BRAND_ALIAS, function($q) {
                    $q->on('b2.BrandId', 'b1.BrandId')
                        ->where('b2.BrandName', $this->brandName);
                })
                ->leftJoin($this->apiDbName . self::ITEMTECH_ALIAS, function ($q) {
                    $q->on('i1.BrandProductId', 'b1.BrandProductId')
                        ->on('s1.ClientId', 'i1.ClientId');
                })->where('i1.ClientId', $clientId)
                ->where(fn($q) => $q->whereNull('i1.ItemTechId')
                    ->orWhere('i1.ClientId', $clientId))
                ->select('b1.BrandProductId', 'i1.ItemTechStatus')
                ->get()
                ->groupBy('BrandProductId')
                ->filter(function ($values) {
                    return $values->every(fn($value) => $value->ItemTechStatus === 'Deleted');
                })->keys()->toArray();
            $this->updateM365ProductsClientId($clientId);
            return $this->fetchM365Assets($clientId, $itemTechId)
                ->leftJoin($this->apiDbName . self::ITEMTECH_ALIAS, function ($q) {
                    $q->on('i1.BrandProductId', 'b1.BrandProductId')
                        ->on('s1.ClientId', 'i1.ClientId');
                })
                ->where(fn($q) => $q->whereNull('i1.BrandProductId')
                    ->whereIn('b1.BrandProductId', $deletedProducts, 'or')
                    ->where(fn($q) => $q->whereNull('i1.ItemTechId')
                        ->orWhere('i1.ClientId', $clientId)))
                ->select(
                    'b1.BrandProductId',
                    'b1.ProductId as Product',
                    'b1.TechTypesId',
                    'b1.TechGroupId',
                    'b1.BrandId',
                    'b2.BrandName as Brand',
                    'b1.ProductDescription as ProductDesc'
                )->distinct()->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private function fetchM365Assets($clientId, $itemTechId) {
        try {
            return DB::connection($this->connection)
                ->table(self::SUBSCRIPTIONSKU_ALIAS)
                ->join($this->apiDbName . self::BRANDPRODUCTMASTER_ALIAS, function($q) use ($clientId) {
                    $q->on('b1.ProductId', 's1.SkuId')
                    ->whereIn('b1.ClientId',[$clientId,ADMIN_CLIENT_ID]);
                })
                ->where('s1.ClientId', $clientId)
                ->join($this->apiDbName . self::BRAND_ALIAS, function($q) {
                    $q->on('b2.BrandId', 'b1.BrandId')
                        ->where('b2.BrandName', $this->brandName);
                })
                ->when(!is_null($itemTechId), fn($q) => $q->where('s1.ItemTechId', $itemTechId));

        } catch (\Exception $e) {
           throw new CustomException($e->getMessage());
        }
    }

    /**
     * upadate products to client 1 if assigned to other client
     * these products are typically from SipSubscriptionSku
     */
    private function updateM365ProductsClientId($clientId) {
        try {
            $user = DB::table('UserClientLink')->where('ClientId', $clientId)->select('UserId')->first();
            $findOtherClientProducts = DB::connection($this->connection)
                ->table(self::SUBSCRIPTIONSKU_ALIAS)
                ->join($this->apiDbName . self::BRANDPRODUCTMASTER_ALIAS, 'b1.ProductId', 's1.SkuId')
                ->join($this->apiDbName . self::BRAND_ALIAS, 'b2.BrandId', 'b1.BrandId')
                ->where('s1.ClientId', $clientId)
                ->where('b2.BrandName', $this->brandName)
                ->where('b1.ClientId', '<>', ADMIN_CLIENT_ID);

            if($findOtherClientProducts->exists()) {
                $productIds = $findOtherClientProducts->pluck('b1.BrandProductId')->toArray();
                DB::table('BrandProductMaster')
                    ->whereIn('BrandProductId', $productIds)
                    ->update(['ClientId' => ADMIN_CLIENT_ID, 'UpdatedBy' => $user->UserId]);

                event(new ProductDataQueuedEvent(
                    $findOtherClientProducts->selectRaw('b1.BrandProductId as id,
                        '.ADMIN_CLIENT_ID.' as ClientId,
                        '.$user->UserId.' as UpdatedBy')
                        ->get()->map(function($item) {
                            return (array)$item;
                        })->toArray(),
                    'bulkUpdate', $user->UserId)
                );
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get list of products
     * that does not have
     * assets created for M365/Azure
     */
    private function getNotCreatedM365Products() {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            return $this->nonCreatedM365Products($clientId);
        } catch (\Exception $e) {
           throw new CustomException($e->getMessage());
        }
    }

    /**
     * create subscription assets automatically
     */
    private function createSubscriptionAssets($req) {
        try {
            $autoUser = getAutomationUserDetails();
            $clientId = $req->ClientId;
            $defaults = DB::table('ClientDefaultBehaviour')
                ->where('ClientId', $clientId)
                ->first();

            $user = DB::table('UserClientLink as ucl')
                ->join('User as u', 'u.UserId', 'ucl.UserId')
                ->where('u.UserStatus', '<>', User::DELETED)
                ->where('ClientId', $clientId)
                ->first();

            $dataSourceId = getHelperFunctions()->getDatasource(
                [DataSource::M365_DATASOURCE_NAME],
                "DataSourceId"
            )[0];

            $itemHierarchy = [];
            if ($defaults && $defaults->AutomaticDiscoveredAssets) {
                $products = $this->nonCreatedM365Products($clientId, $req->ItemTechId);
                $createdItemTech = [];
                foreach ($products as $product) {

                    $assetArgs = [
                        'product' => $product,
                        'user' => $user,
                        'clientId' => $clientId,
                        'defaults' => $defaults,
                        'req' => $req,
                        'comment' => '',
                        'autoUser' => $autoUser,
                        'dataSourceId' => $dataSourceId
                    ];

                    $res = Technology::createItemTech(
                        $this->prepareAssetRequest($assetArgs)
                    );

                    array_push($itemHierarchy, [
                        'ItemTechChildId' => $res['ItemTechId'],
                        'ItemTechParentId' => $req->ItemTechId,
                        'ClientId' => $clientId,
                        'CreatedBy' => $autoUser->UserId,
                        'UpdatedBy' => $autoUser->UserId
                    ]);

                    array_push($createdItemTech, $res['ItemTechId']);
                }

                $fetchAssets = $this->fetchM365Assets($clientId, $req->ItemTechId)
                    ->join($this->apiDbName . self::ITEMTECH_ALIAS, function ($q) {
                        $q->on('i1.BrandProductId', 'b1.BrandProductId')
                            ->on('s1.ClientId', 'i1.ClientId');
                    })
                    ->whereNotIn('i1.ItemTechId', $createdItemTech)
                    ->selectRaw(
                        'i1.ItemTechId'
                    )->distinct()->get()->toArray();

                // link child assets to requested M365 parent asset
                foreach($fetchAssets as $asset) {
                    array_push($itemHierarchy, [
                        'ItemTechChildId' => $asset->ItemTechId,
                        'ItemTechParentId' => $req->ItemTechId,
                        'ClientId' => $clientId,
                        'CreatedBy' => $autoUser->UserId,
                        'UpdatedBy' => $autoUser->UserId
                    ]);
                }
                DB::table($this->apiDbName . '.ItemTechHierarchy')->insert($itemHierarchy);
            }
        } catch (\Exception $e) {
           throw new CustomException($e->getMessage());
        }
    }

    private function prepareAssetRequest(array $args) {

        $lifeCycleStatus = DB::table('LifeCycleStatus')
            ->where([
                'TechTypesId' => $args['product']->TechTypesId,
                'LifeCycleStatus' => ACTIVE
            ])->first();
        $techAttributes = TechTypeTechAttributeLink::with('techAttribute')
            ->where(['TechTypesId' => $args['product']->TechTypesId])
            ->whereHas('techAttribute', fn($q) => $q->where('TechAttributesStatus', ACTIVE))
            ->pluck('TechAttributeId')->toArray();
        $techGroupLinkId = TechGroupTechTypeLink::where([
            'TechGroupId' => $args['product']->TechGroupId,
            'TechTypesId' => $args['product']->TechTypesId
        ])->first();
        if ($techGroupLinkId) {
            $groupAndTypeLinkedAttributes = TechGroupTypeTechAttrbuteLink::with('techAttribute')
                ->where([
                    'TechGroupTypeId' => $techGroupLinkId->TechGroup_TechType_LinkId,
                    'Status' => ACTIVE
                ])
                ->whereHas('techAttribute', fn($q) => $q->where('TechAttributesStatus', ACTIVE))
                ->pluck('TechAttributeId')->toArray();
        }
        $attributes = array_fill_keys(
            array_map(
                function ($value) {
                    return 'DYNA_' . $value;
                },
                array_merge(
                    $techAttributes,
                    isset($groupAndTypeLinkedAttributes)
                        ? $groupAndTypeLinkedAttributes
                        : []
                )
            ),
            ''
        );
        $maxAssetId = ItemTech::where('ClientId', $args['clientId'])
            ->where('AssetId', 'like', "{$args['clientId']}-%")
            ->selectRaw("MAX(
            CAST(
                CASE
                    WHEN SUBSTRING_INDEX(AssetId, '-', -1) REGEXP '^[0-9]+$'
                    THEN SUBSTRING_INDEX(AssetId, '-', -1)
                    ELSE '0'
                END AS UNSIGNED)
            ) AS MaxAssetId")
            ->first()->MaxAssetId;

        $args['req']->merge([
            'BrandProductId' => $args['product']->BrandProductId,
            'TechTypesId' => $args['product']->TechTypesId,
            'TechGroupId' => $args['product']->TechGroupId,
            'BrandId' => $args['product']->BrandId,
            'AddressBookId' => $args['defaults']->AddressBookId,
            'DepartmentId' => $args['defaults']->DepartmentId,
            'UserId' => $args['user']->UserId,
            'AssetId' => $args['clientId'] . '-' . ($maxAssetId + 1),
            'LifeCycleStatusId' => $lifeCycleStatus->LifeCycleStatusId,
            'Type' => 'Save',
            'UI' => false,
            'ItemTechDocLink' => [],
            'ClientId' => $args['clientId'],
            'BudgetCurrencyID' => 1,
            'ActualPaymentCurrencyID' => 1,
            'Comment' => $args['comment'],
            ...$attributes
        ]);

        if (isset($args['dataSourceId'])) {
            $args['req']->merge([
                'DataSourceId' => $args['dataSourceId'],
            ]);
        }

        // this condition means we have autouser
        // autouser is coming only from subscription auto create asset
        if (isset($args['autoUser'])) {
            $args['req']->merge([
                'Source' => 'SIP',
                'AutoUserId' => $args['autoUser']->UserId,
                'ItemAssignedId' => $args['defaults']->ItemAssignedId
            ]);
        }

        return $args['req'];
    }

    private function userReportSubquery($clientId, $itemTechId, $workerId)
    {
        try {
            $vTmpEnterprisepack3Query = DB::Connection($this->connection)->table('SipUserLicenseDetails')
                ->select(
                    'ClientId as ClientId_LicenseDetails',
                    DB::raw('MAX(WorkerId) as max_WorkerId_LicenseDetails')
                )
                ->where([
                    ['ClientId', '=', $clientId],
                    ['ItemTechId', '=', $itemTechId],
                ])
                ->groupBy('ClientId','WorkerId');
            return DB::connection($this->connection)->table('SipUserLicenseDetailsServicePlan as sub1')
                ->join('SipUserLicenseDetails as sub2', 'sub1.LicenseDetailsId', '=', 'sub2.LicenseDetailsId')
                ->join('SipUser as sp', 'sp.ProductUserId', '=', 'sub2.ProductUserId')
                ->joinSub($vTmpEnterprisepack3Query, 't3', function ($join) {
                    $join->on('t3.ClientId_LicenseDetails', '=', 'sub2.ClientId')
                        ->on('t3.max_WorkerId_LicenseDetails', '=', 'sub2.WorkerId');
                })
                ->select([
                    'sub2.ClientId as ClientId_LicenseDetails',
                    't3.max_WorkerId_LicenseDetails as max_WorkerId_LicenseDetails',
                    'sub2.ProductUserId',
                    'sub2.LicenseDetailsId',
                    'sp.UserPrincipalName as UserPrincipalName_SipUser',
                    'sp.JobTitle',
                    'sub2.SkuPartNumber as SkuPartNumber_LicenseDetails',
                    DB::raw('COUNT(DISTINCT sub1.ServicePlanName) as cnt_ServicePlanName'),
                    DB::raw('COUNT(DISTINCT sub1.ServicePlanId) as cnt_ServicePlanId'),
                    'sp.LastLogin'
                ])
                ->where('sub2.ClientId', $clientId)
                ->where('sub2.WorkerId', $workerId)
                ->groupBy([
                    'sub2.ClientId',
                    't3.max_WorkerId_LicenseDetails',
                    'sub2.ProductUserId',
                    'sub2.LicenseDetailsId',
                    'sp.UserPrincipalName',
                    'sp.JobTitle',
                    'sp.LastLogin'
                ])
                ->orderBy('sub2.ClientId')
                ->orderBy('t3.max_WorkerId_LicenseDetails')
                ->orderBy('sp.JobTitle', 'desc');
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    /**
     * user report view changed to query
     */
    private function userReportView($clientId, $subscriptionStatus, $workerId, $itemTechId, $fromDasboard = false) { //NOSONAR
        try {
            $t2Subquery = $this->userReportSubquery($clientId, $itemTechId, $workerId);
            $t1 = $this->t1Subquery($clientId, $workerId);
            $t4 = $this->t4Subquery($clientId, $workerId);
            // Main query with subquery and joins
            return DB::table(DB::raw("(
                SELECT t1.ClientId_SubsSku AS ClientId_SubsSku,
                    t1.BrandProductId_SubsSku AS BrandProductId_SubsSku,
                    t1.SkuId_SubsSku AS SkuId_SubsSku,
                    t1.SkuPartNumber_SubsSku AS SkuPartNumber_SubsSku,
                    t1.WorkerId AS WorkerId,
                    t1.CapabilityStatus AS CapabilityStatus,
                    t1.max_ConsumedUnits AS max_ConsumedUnits,
                    t1.avg_ConsumedUnits AS avg_ConsumedUnits,
                    t2.ClientId_LicenseDetails,
                    t2.max_WorkerId_LicenseDetails,
                    t2.ProductUserId,
                    t2.LicenseDetailsId,
                    t2.UserPrincipalName_SipUser,
                    t2.JobTitle,
                    t2.SkuPartNumber_LicenseDetails,
                    t2.cnt_ServicePlanName,
                    t2.LastLogin,
                    t2.cnt_ServicePlanId,
                    t4.ClientId_UserDetail,
                    t4.BrandProductId_UserDetail,
                    t4.max_WorkerId_UserDetail,
                    t4.UserPrincipalName_UserDetail,
                    t4.ActivationProduct,
                    t4.ReportType,
                    t4.max_ReportRefreshDate,
                    t4.ExchangeLicense,
                    t4.ExchangeLicenseAssignDate,
                    t4.ExchangeLastActivityDate,
                    t4.OneDriveLicense,
                    t4.OneDriveLicenseAssignDate,
                    t4.OneDriveLastActivityDate,
                    t4.SharePointLicense,
                    t4.SharePointLicenseAssignDate,
                    t4.SharePointLastActivityDate,
                    t4.SkypeForBusinessLicense,
                    t4.SkypeForBusinessLicenseAssignDate,
                    t4.SkypeForBusinessLastActivityDate,
                    t4.TeamsLicense,
                    t4.TeamsLicenseAssignDate,
                    t4.TeamsLastActivityDate,
                    t4.YammerLicense,
                    t4.YammerLicenseAssignDate,
                    t4.YammerLastActivityDate
                FROM (".$t1->toSql().") AS t1
                LEFT JOIN (" . $t2Subquery->toSql() . ") AS t2
                ON t1.ClientId_SubsSku = t2.ClientId_LicenseDetails
                AND t1.SkuPartNumber_SubsSku = t2.SkuPartNumber_LicenseDetails
                LEFT JOIN (".$t4->toSql().") AS t4
                ON t4.ClientId_UserDetail = t2.ClientId_LicenseDetails
                AND t4.UserPrincipalName_UserDetail = t2.UserPrincipalName_SipUser
                AND t4.BrandProductId_UserDetail = t1.BrandProductId_SubsSku
            ) AS s1"))
                ->leftJoin($this->apiDbName . '.BrandProductMaster as a9', function($q) {
                    $q->on('s1.SkuId_SubsSku', '=', 'a9.ProductId')
                        ->on('a9.BrandId', DB::raw("'".$this->brandId."'"));
                })
                ->when(!$fromDasboard, function ($q) {
                    $q->select([
                        's1.ClientId_SubsSku as ClientId',
                        's1.SkuId_SubsSku as SkuId',
                        's1.BrandProductId_SubsSku as BrandProductId',
                        'a9.ProductId',
                        's1.max_WorkerId_LicenseDetails',
                        'a9.ProductDescription',
                        'a9.ProductFeatures',
                        DB::raw(getHelperFunctions()->m365Lastdates(-60, 0) . ' AS last_60days'),
                        DB::raw(getHelperFunctions()->m365Lastdates(-90, -61) . ' AS last_90days'),
                        DB::raw(getHelperFunctions()->m365Lastdates(-91) . ' AS old_90days'),
                    ]);
                })
                ->when($fromDasboard, function ($q) {
                    $q->select([
                        's1.ClientId_SubsSku as ClientId',
                        's1.SkuId_SubsSku as SkuId',
                        's1.BrandProductId_SubsSku as BrandProductId',
                        'a9.ProductId',
                        's1.max_WorkerId_LicenseDetails',
                        'a9.ProductDescription',
                        'a9.ProductFeatures',
                        's1.LastLogin',
                        DB::raw(getHelperFunctions()->m365Lastdates(-60, 0) . ' AS last_60days'),
                        DB::raw(getHelperFunctions()->m365Lastdates(-90, -61) . ' AS last_90days'),
                        DB::raw(getHelperFunctions()->m365Lastdates(-91) . ' AS old_90days'),
                        's1.UserPrincipalName_SipUser',
                        's1.SkuPartNumber_SubsSku',
                        's1.ProductUserId',
                        's1.JobTitle',
                        's1.SkuPartNumber_LicenseDetails',
                        's1.ExchangeLastActivityDate',
                        's1.OneDriveLastActivityDate',
                        's1.SharePointLastActivityDate',
                        's1.TeamsLastActivityDate',
                        's1.YammerLastActivityDate',
                        's1.SkypeForBusinessLastActivityDate'
                    ]);
                })
                ->where('s1.ClientId_SubsSku', $clientId)
                ->whereIn('s1.SkuId_SubsSku', $this->microsoftData($subscriptionStatus))
                ->when(!$fromDasboard, function ($q) {
                    $q->groupBy([
                        's1.ClientId_SubsSku',
                        's1.SkuId_SubsSku',
                        's1.BrandProductId_SubsSku',
                        's1.max_WorkerId_LicenseDetails',
                        'a9.ProductId',
                        'a9.ProductDescription',
                        'a9.ProductFeatures'
                    ]);
                })->when($fromDasboard, function ($q) {
                    $q->groupBy([
                        's1.ClientId_SubsSku',
                        's1.SkuId_SubsSku',
                        's1.BrandProductId_SubsSku',
                        's1.max_WorkerId_LicenseDetails',
                        'a9.ProductId',
                        'a9.ProductDescription',
                        'a9.ProductFeatures',
                        's1.LastLogin',
                        's1.UserPrincipalName_SipUser',
                        's1.SkuPartNumber_SubsSku',
                        's1.ProductUserId',
                        's1.JobTitle',
                        's1.SkuPartNumber_LicenseDetails',
                        's1.ExchangeLastActivityDate',
                        's1.OneDriveLastActivityDate',
                        's1.SharePointLastActivityDate',
                        's1.TeamsLastActivityDate',
                        's1.YammerLastActivityDate',
                        's1.SkypeForBusinessLastActivityDate'
                    ]);
                });
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private function t1Subquery($clientId, $workerId) {
        try {
            return DB::table(DB::raw("(
                select SipSubscriptionSku.ClientId AS ClientId_SubsSku,
                SipSubscriptionSku.BrandProductId AS BrandProductId_SubsSku,
                SipSubscriptionSku.SkuId AS SkuId_SubsSku,
                SipSubscriptionSku.SkuPartNumber AS SkuPartNumber_SubsSku,
                SipSubscriptionSku.WorkerId AS WorkerId,
                SipSubscriptionSku.CapabilityStatus AS CapabilityStatus,
                max(SipSubscriptionSku.ConsumedUnits) AS max_ConsumedUnits,
                round(avg(SipSubscriptionSku.ConsumedUnits),1) AS avg_ConsumedUnits
                    from SipSubscriptionSku
                    where ClientId = ".$clientId."
                    AND WorkerId = ".$workerId."
                    group by
                        SipSubscriptionSku.ClientId,
                        SipSubscriptionSku.BrandProductId,
                        SipSubscriptionSku.SkuId,
                        SipSubscriptionSku.SkuPartNumber,
                        SipSubscriptionSku.WorkerId,
                        SipSubscriptionSku.CapabilityStatus
                ) AS t1"));
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private function t4Subquery($clientId, $workerId) {
        try {
            return DB::table(DB::raw('
                (select t1.ClientId AS ClientId_UserDetail,
                    t1.BrandProductId AS BrandProductId_UserDetail,
                    max(t1.WorkerId) AS max_WorkerId_UserDetail,
                    t1.UserPrincipalName AS UserPrincipalName_UserDetail,
                    t1.ActivationProduct AS ActivationProduct,
                    t1.ReportType AS ReportType,
                    max(t1.ReportRefreshDate) AS max_ReportRefreshDate,
                    t1.ExchangeLicense AS ExchangeLicense,
                    t1.ExchangeLicenseAssignDate AS ExchangeLicenseAssignDate,
                    t1.ExchangeLastActivityDate AS ExchangeLastActivityDate,
                    t1.OneDriveLicense AS OneDriveLicense,
                    t1.OneDriveLicenseAssignDate AS OneDriveLicenseAssignDate,
                    t1.OneDriveLastActivityDate AS OneDriveLastActivityDate,
                    t1.SharePointLicense AS SharePointLicense,
                    t1.SharePointLicenseAssignDate AS SharePointLicenseAssignDate,
                    t1.SharePointLastActivityDate AS SharePointLastActivityDate,
                    t1.SkypeForBusinessLicense AS SkypeForBusinessLicense,
                    t1.SkypeForBusinessLicenseAssignDate AS SkypeForBusinessLicenseAssignDate,
                    t1.SkypeForBusinessLastActivityDate AS SkypeForBusinessLastActivityDate,
                    t1.TeamsLicense AS TeamsLicense,
                    t1.TeamsLicenseAssignDate AS TeamsLicenseAssignDate,
                    t1.TeamsLastActivityDate AS TeamsLastActivityDate,
                    t1.YammerLicense AS YammerLicense,
                    t1.YammerLicenseAssignDate AS YammerLicenseAssignDate,
                    t1.YammerLastActivityDate AS YammerLastActivityDate from
                        (SipActiveUserDetail t1 join
                            (select SipActiveUserDetail.ClientId AS t2_ClientId,
                                SipActiveUserDetail.BrandProductId AS t2_BrandProductId,
                                SipActiveUserDetail.UserPrincipalName AS t2_UserPrincipalName,
                                max(SipActiveUserDetail.WorkerId) AS max_WorkerId from
                                    SipActiveUserDetail
                                        where SipActiveUserDetail.WorkerId = '.$workerId.'
                                        and SipActiveUserDetail.ClientId = '.$clientId.'
                                        group by SipActiveUserDetail.ClientId,
                                            SipActiveUserDetail.BrandProductId,
                                            SipActiveUserDetail.UserPrincipalName) t2
                                                on(((t2.t2_ClientId = t1.ClientId)
                                                and (t2.t2_BrandProductId = t1.BrandProductId)
                                                and (t2.max_WorkerId = t1.WorkerId)
                                                and (t2.t2_UserPrincipalName = t1.UserPrincipalName))))
                                                group by t1.ClientId,
                                                    t1.BrandProductId,
                                                    t1.UserPrincipalName,
                                                    t1.ActivationProduct,
                                                    t1.ReportType,
                                                    t1.ExchangeLicense,
                                                    t1.ExchangeLicenseAssignDate,
                                                    t1.ExchangeLastActivityDate,
                                                    t1.OneDriveLicense,
                                                    t1.OneDriveLicenseAssignDate,
                                                    t1.OneDriveLastActivityDate,
                                                    t1.SharePointLicense,
                                                    t1.SharePointLicenseAssignDate,
                                                    t1.SharePointLastActivityDate,
                                                    t1.SkypeForBusinessLicense,
                                                    t1.SkypeForBusinessLicenseAssignDate,
                                                    t1.SkypeForBusinessLastActivityDate,
                                                    t1.TeamsLicense,
                                                    t1.TeamsLicenseAssignDate,
                                                    t1.TeamsLastActivityDate,
                                                    t1.YammerLicense,
                                                    t1.YammerLicenseAssignDate,
                                                    t1.YammerLastActivityDate) as t4'));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());//NOSONAR
        }
    }

    private function microsoftData($status = [ACTIVE]) {
        try {
            return DB::connection($this->connection)->table('MicrosoftLicensingServicePlanReference')
                ->select('GuId')
                ->whereIn('Status', $status)
                ->distinct()
                ->pluck('GuId')->toArray();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * function to get tanium hardware details for report
     */
    private function getTaniumHardwareDetails($req, $workerId) {
        try {
            //sorting
            $storageSortData = array_filter($req->Sort['Storage']);
            $diskSortData = array_filter($req->Sort['Disk']);
            $storagePerPage = $req->storagePerPage ?? DEFAULT_PAGE_SIZE;
            $diskPerPage = $req->diskPerPage ?? DEFAULT_PAGE_SIZE;
            if (empty($storageSortData) || empty($diskSortData)) {
                $storageSortData = empty($storageSortData) ? ['Id' => 'desc'] : $storageSortData;
                $diskSortData = empty($diskSortData) ? ['Id' => 'desc'] : $diskSortData;
            }
            $assetDetails = DB::connection($this->connection)->table('SipTaniumAsset as sta')
                ->select(
                    'sta.Id',
                    'sta.AssetId',
                    'sta.SerialNumber',
                    'sta.Model',
                    'sta.Manufacturer',
                    'sta.ChassisType as Type',
                    'sta.CpuCore as CoreNumber',
                    'sta.CpuSpeed',
                    'sta.CpuProcessor',
                    'sta.NumberOfLogicalProcessor as LogicalProcessor',
                    'sta.Ram as Capacity',
                    'sta.CpuManufacturer'
                )
                ->where('sta.ClientId', $req->ClientId)
                ->where('sta.AssetId', $req->TaniumAssetId)
                ->where('sta.WorkerId', $workerId)
                ->whereNull('sta.DeletedBy')
                ->first();
            // BIOS details
            $bios = [
                'Id' => $assetDetails->Id,
                'SerialNumber' => $assetDetails->SerialNumber,
                'Manufacturer' => $assetDetails->Manufacturer,
                'Model' => $assetDetails->Model,
                'Type' => $assetDetails->Type
            ];

            //processor details
            $processor = [
                'Id' => $assetDetails->Id,
                'Type' => $assetDetails->Type,
                'Manufacturer' => $assetDetails->CpuManufacturer,
                'CoreNumber' => $assetDetails->CoreNumber,
                'CpuSpeed' => getHelperFunctions()->normalizeFrequencyToMHz($assetDetails->CpuSpeed) ?? null,
                'CpuProcessor'=> $assetDetails->CpuProcessor,
                'LogicalProcessor' => $assetDetails->LogicalProcessor
            ];

            // memory details
            $memory = [
                'Id' => $assetDetails->Id,
                'Capacity' => $assetDetails->Capacity
            ];

            $storageData = DB::connection($this->connection)->table('SipTaniumCiPhysicalDisk as spd')
            ->select(
                'spd.Id',
                'spd.AssetId',
                'spd.PhysicalDiskName',
                'spd.DeviceInterface',
                'spd.Manufacturer',
                'spd.DeviceId',
                'spd.Model',
                'spd.Size as DiskSize',
                'spd.SerialNumber',
                'spd.StorageType',
            )
            ->where('spd.ClientId', $req->ClientId)
            ->where('spd.AssetId', $req->TaniumAssetId)
            ->where('spd.WorkerId', $workerId)
            ->whereNull('spd.DeletedBy');
            //apply sorting
            foreach ($storageSortData as $key => $value) {
                $storageData->orderBy($key, $value);
            }
            $storage = $storageData->paginate($storagePerPage,["*"],"PageStorage");

            $diskData = DB::connection($this->connection)->table('SipTaniumCiLogicalDisk as sld')
            ->select(
                'sld.Id',
                'sld.AssetId',
                'sld.LogicalDiskName',
                'sld.Label',
                'sld.MediaType',
                'sld.FileSystem',
                'sld.MountPoint',
                'sld.FreeSpace',
                'sld.Size as TotalSpace'
            )
            ->where('sld.ClientId', $req->ClientId)
            ->where('sld.AssetId', $req->TaniumAssetId)
            ->where('sld.WorkerId', $workerId)
            ->whereNull('sld.DeletedBy');
            //apply sorting
            foreach ($diskSortData as $key => $value) {
                $diskData->orderBy($key, $value);
            }
            $disk = $diskData->paginate($diskPerPage,["*"],"PageDisk");

            return [
                'bios' => [$bios],
                'processor' => [$processor],
                'memory' => [$memory],
                'storage' => $storage,
                'disk' => $disk
            ];

        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * function to get tanium network details for report
     */
    private function getTaniumNetworkDetails($req, $workerId) {
        try {
            $req->Sort = (array)$req->Sort;
            $sortData = array_filter($req->Sort);
            //Default sorting
            if (!count($sortData)) {
                $sortData = ['Id' => 'desc'];
            }
            $networkData = DB::connection($this->connection)->table('SipTaniumCiNetworkAdapter as sna')
            ->select(
                'sna.Id',
                'sna.NetworkAdapterName',
                'sna.SubnetMask',
                'sna.Ipv4Address',
                'sna.Gateway',
                'sna.MacAddress',
                'sna.DhcpEnabled',
                'sna.Manufacturer',
                'sna.Model',
                'sna.Ipv6Address',
                'sna.Speed'
            )
                ->where('sna.ClientId', $req->ClientId)
                ->where('sna.AssetId', $req->TaniumAssetId)
                ->where('sna.WorkerId', $workerId)
                ->whereNull('sna.DeletedBy');
            foreach ($sortData as $key => $value) {
                $networkData->orderBy($key, $value);
            }
            return $networkData->paginate();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }
    /**
     * function to get tanium software details for report
     */
    private function getTaniumSoftwareDetails($req, $workerId) {
        // We need to ensure that pagination is done at the SQL level.
        try {
            $sortData = [
                'installedApplication' => array_filter($req->Sort['installedApplication']),
                'windowInstallerApplication' => array_filter($req->Sort['windowInstallerApplication']),
                'siuInstalledProduct' => array_filter($req->Sort['siuInstalledProduct']),
            ];
            $installedApplicationPerPage = $req->installedApplicationPerPage ?? LocationType::PAGE_COUNT_10;
            $windowInstallerApplicationPerPage = $req->windowInstallerApplicationPerPage ?? LocationType::PAGE_COUNT_10;
            $siuInstalledProductPerPage = $req->siuInstalledProductPerPage ?? LOcationType::PAGE_COUNT_10;

            foreach ($sortData as $key => $data) {
                if (empty($data)) {
                    $sortData[$key] = ['Id' => 'desc'];
                }
            }

            // Fetch installed applications
            $installedApplication = $this->fetchData(
                'SipTaniumCiInstalledApplication as sia',
                $req,
                $workerId,
                $sortData['installedApplication'],
                [
                    'Id',
                    'InstalledAppName',
                    'Version',
                    'Vendor',
                    'InstalledAppSource',
                    'Access',
                    'NormalizedName',
                    'NormalizedVendor'
                ],
                'PageIa',
                $installedApplicationPerPage
            );

            // Fetch Windows Installer applications
            $windowInstallerApplication = $this->fetchData(
                'SipTaniumCiWindowsInstallerApplication as swia',
                $req,
                $workerId,
                $sortData['windowInstallerApplication'],
                [
                    'Id',
                    'WindowsInstallerAppName',
                    'Version',
                    'Vendor',
                    'ProductCode',
                    'Access',
                    'WindowsInstallerAppSource'
                ],
                'PageWia',
                $windowInstallerApplicationPerPage
            );

            // FIXME: Can't we do this in the query itself?
            foreach ($windowInstallerApplication as $application) {
                $application->ProductCode = trim($application->ProductCode, '{}');
            }

            // Fetch SIU installed products
            $siuInstalledProduct = $this->fetchData(
                'SipTaniumCiSiuInstalledProduct as scip',
                $req,
                $workerId,
                $sortData['siuInstalledProduct'],
                [
                    'Id',
                    'ProductId',
                    'InstalledProductName',
                    'Vendor',
                    'Version',
                    'Used'
                ],
                'PageIp',
                $siuInstalledProductPerPage
            );

            return [
                'installedApplication' => $installedApplication,
                'windowInstallerApplication' => $windowInstallerApplication,
                'siuInstalledProduct' => $siuInstalledProduct
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    // Helper method to fetch data from the database
    private function fetchData($table, $req, $workerId,$sortData, $selectColumns, $pageName, $perPage) {
        $query = DB::connection($this->connection)->table($table)
            ->select($selectColumns)
            ->where('ClientId', $req->ClientId)
            ->where('AssetId', $req->TaniumAssetId)
            ->where('WorkerId', $workerId)
            ->whereNull('DeletedBy');

        foreach ($sortData as $key => $value) {
            $query->orderBy($key, $value);
        }

        return $query->paginate(
            $perPage,
            ["*"],
            $pageName
        );
    }

    // Tanium Report End

    /**
     * * TENABLE REPORT
     */
    private function tenableReport($req) {
        try {
            $query = DB::connection($this->connection)->table('SipTenableAssets as sta')
                ->select(
                    'sta.id',
                    'sta.AssetCreatedAt',
                    'sta.AssetUpdatedAt',
                    'sta.AwsEc2InstanceId',
                    'sta.BiosUuid',
                    'sta.Hostname as HostName',
                    'sta.Ipv4',
                    'sta.MacAddress',
                    'sta.OperatingSystem as OSName',
                    'sta.SystemType',
                    'sta.CreatedAt as createdAt',
                    'sta.CreatedBy as createdBy',
                    'sta.DeletedAt as  deletedAt',
                    'sta.DeletedBy as deletedBy',
                    'sta.UpdatedAt as updatedAt',
                    'sta.UpdatedBy as updatedBy',
                    'sta.ApiId as apiId',
                    'sta.ClientId as clientId',
                    'sta.BrandProductId as brand_product_id',
                    'sta.ItemTechId as itemTechId',
                    'it.assetId as assetId',
                    'sta.WorkerId as workerId'
                )
                ->join($this->apiDbName . '.' . ITEMTECH_ALIAS, 'it.itemTechId', '=', 'sta.ItemTechId')
                ->where('sta.ClientId', $req->clientId)
                ->whereNull('sta.DeletedBy')
                ->orderBy('sta.id');

            if ($req->id) {
                $query->where('sta.id', $req->id);
                $result = $query->get();
            } else {
                $result = $query->paginate($req->PerPage);
            }

            foreach ($result as $item) {
                if (isset($item->MacAddress)) {
                    $item->MacAddress = json_decode($item->MacAddress);
                }
            }
            if ($req->id) {
                $result = ['bios' => $result];
            }
            return $result;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public function getWorkerId($clientId, $brandProductId)
    {
        try {
            $workerId = DB::connection($this->connection)
                ->table('SipWorker')
                ->selectRaw('ifnull(max(WorkerId), 0) as WorkerId')
                ->where('ClientId', $clientId)
                ->where('Status', COMPLETED_STATUS)
                ->where('BrandProductId', $brandProductId)->value('WorkerId');

            return $workerId ?? throw new CustomException('Worker ID not found for the given client and product');
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function getConnectorIntegrationClientId($clientId, $brandProductId) {
        try {
            return DB::connection($this->connection)
                ->table('SipIntegrationClient')
                ->where('ClientId', $clientId)
                ->where('Status', ACTIVE)
                ->where('ProductTenantId', '<>', '')
                ->where('BrandProductId', $brandProductId)
                ->value('IntegrationClientId');
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    public function getConnectorItemTechId($integrationClientId) {
        try {
            return DB::connection($this->connection)
                ->table('SipIntegrationClient')
                ->where('IntegrationClientId', $integrationClientId)
                ->value('ItemTechId') ?? null;
        } catch (QueryException $e) {
            // Handle database query exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }
    }

    /**
     * Apply subscription type filter to the query.
     *
     * Conditions:
     * - Paid:
     *   - SubscriptionStatus = 'Active' AND (BudgetPayment >= 0 OR BudgetPayment IS NULL)
     *   - OR SubscriptionStatus = 'Inactive' AND BudgetPayment > 0
     *
     * - Free:
     *   - SubscriptionStatus = 'Inactive' AND (BudgetPayment = 0 OR BudgetPayment IS NULL)
     *
     * Note: A subscription is considered "Paid" if its status is "Active".
     */
    protected function applySubscriptionTypeFilter($query, string $subscriptionType)
    {
        return match (strtolower($subscriptionType)) {
            MicrosoftSubscriptionType::PAID => $query->where(function ($q) {
                $q->where(function ($subQuery) {
                    $subQuery->where('SubscriptionStatus', 'Active')
                        ->where(function ($inner) {
                            $inner->where('BudgetPayment', '>=', 0)
                                ->orWhereNull('BudgetPayment');
                        });
                })->orWhere(function ($subQuery) {
                    $subQuery->where('SubscriptionStatus', 'Inactive')
                        ->where('BudgetPayment', '>', 0);
                });
            }),

            MicrosoftSubscriptionType::FREE => $query->where(function ($q) {
                $q->where(function ($inner) {
                    $inner->where('BudgetPayment', '=', 0)
                        ->orWhereNull('BudgetPayment');
                })->where('SubscriptionStatus', 'Inactive');
            }),
        };
    }
}
