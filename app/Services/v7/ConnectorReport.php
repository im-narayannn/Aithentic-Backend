<?php

namespace App\Services\v7;

use App\Models\Technology\ItemTech;
use Illuminate\Support\Facades\DB;
use App\Services\Traits\v7\ConnectorTrait;
use App\Services\v7\SubscriptionConnectors;

class ConnectorReport extends SubscriptionConnectors {
    use ConnectorTrait;
    /**
     * connection name for sip database to distinguish database and user
     */
    protected $connection = 'mysql_sip';
    protected $apiDbName;
    public function __construct() {
        $this->apiDbName = config('database.connections.mysql.database');
    }

    public function getAction($methodName, $req) {
        switch ($methodName) {
            case 'brandReport':
                $response = $this->brandReport($req);
                break;
            case 'productReport':
                $response = $this->productReport($req);
                break;
            case 'userReport':
                $response = $this->userReport($req);
                break;
            case 'getSubscriptionInfo':
                $response = $this->getSubscriptionInfo($req);
                break;
            case 'getSubscriptionProductInfo':
                $response = $this->getSubscriptionProductInfo($req);
                break;
            case 'getSubscriptionUserInfo':
                $response = $this->getSubscriptionUserInfo($req);
                break;
            case 'getAssetList':
                $response = $this->getAssetList($req);
                break;
            case 'getTaniumReport':
                $response = $this->getTaniumReport($req);
                break;
            case 'getNotCreatedM365Products':
                $response = $this->getNotCreatedM365Products();
                break;
            default:
                $response = "Invalid method name";
                break;

        }

        return $response;
    }

    private function brandReport() {
        try {
            $user = auth('api')->user();
            return $this->brandReportTrait($user);
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function productReport($req) {
        try {
            $sort = getSorting($req->Sort, 'SkuId', 'asc');
            return $this->productReportTrait($req, $sort);
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function userReport($req) {
        try {
            $sort=getSorting($req->Sort, 'SkuId', 'asc');
            return $this->userReportTrait($req, $sort);
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function getSubscriptionInfo($req) {
        try {
            $result = $this->brandReportQuery();
            $user = auth('api')->user();
            $worker = $this->findMicrosoftWorker($user->userClientLink->ClientId);

            return DB::connection('mysql_sip')->table(DB::raw('(' . $result[0]->toSql() . ') as a1'))
                ->leftJoin(DB::raw('(' . $result[1] . ') as a2'), function ($join) {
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
                    'a1.TechClientId' => '',
                    'a1.SipClientId' => '',
                    'a1.ItemTechId' => ''
                ])->setBindings([
                    ACTIVE,
                    $user->userClientLink->ClientId,
                    MICROSOFT_BRAND,
                    PRODUCT_M365,
                    ACTIVE,
                    $user->userClientLink->ClientId,
                    $worker->WorkerId,
                    $user->userClientLink->ClientId,
                    $this->microsoftData(),
                    $user->userClientLink->ClientId,
                    $user->userClientLink->ClientId,
                    $req->ItemTechId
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
                )->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function getSubscriptionProductInfo($req) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $subquery = $this->userReportView($clientId)->toSql();
            $worker = $this->findMicrosoftWorker($clientId);
            $subscriptionOverview = DB::connection('mysql_sip')->table(DB::raw("
                (SELECT
                    a2.ClientId,
                    a9.BrandProductId,
                    a2.SkuId,
                    a9.ProductDescription AS SkuPartNumber,
                    a1.Enabled,
                    a1.Suspended,
                    a1.Warning,
                    GROUP_CONCAT(DISTINCT a3.ItemTechId) AS ItemTechId,
                    GROUP_CONCAT(DISTINCT a3.AssetId) AS AssetId,
                    GROUP_CONCAT(DISTINCT a5.BudgetPaymentValue) AS BudgetPayment,
                    GROUP_CONCAT(DISTINCT a6.CostTypeName) AS CostType,
                    GROUP_CONCAT(DISTINCT a7.PaymentTypeName) AS PaymentType,
                    GROUP_CONCAT(DISTINCT a8.PaymentPeriodName) AS PaymentPeriod,
                   ROUND(
                        (ur.old_90days /
                        (ur.last_60days + ur.last_90days + ur.old_90days)) * 100,
                        2
                    ) AS inactive_percentage
                FROM SipPrepaidUnit AS a1
                JOIN SipSubscriptionSku AS a2 ON a1.SubscriptionSkuId = a2.SubscriptionSkuId
                LEFT JOIN {$this->apiDbName}.BrandProductMaster AS a9 ON a2.SkuId = a9.ProductId
                LEFT JOIN {$this->apiDbName}.ItemTech AS a3 ON a2.ClientId = a3.ClientId
                    AND a3.BrandProductId = a9.BrandProductId
                    AND a3.ItemTechStatus = 'ACTIVE'
                LEFT JOIN {$this->apiDbName}.TechCostItemTechLink AS a4 ON a4.ItemTechId = a3.ItemTechId
                LEFT JOIN {$this->apiDbName}.TechCost AS a5 ON a4.TechCostId = a5.TechCostId
                LEFT JOIN {$this->apiDbName}.CostType AS a6 ON a5.CostTypeId = a6.CostTypeId
                LEFT JOIN {$this->apiDbName}.PaymentType AS a7 ON a5.PaymentTypeId = a7.PaymentTypeId
                LEFT JOIN {$this->apiDbName}.PaymentPeriod AS a8 ON a5.PaymentPeriodId = a8.PaymentPeriodId
                LEFT JOIN (
                    $subquery
                ) AS ur ON ur.ClientId = a2.ClientId
                    AND ur.BrandProductId = a9.BrandProductId
                    AND ur.SkuId = a2.SkuId
                WHERE
                    a2.ClientId = ?
                    AND a2.SkuId in (select GuId from MicrosoftLicensingServicePlanReference where Status = ?)
                    AND a2.WorkerId = ".$worker->WorkerId."
                    AND a3.ItemTechId = ?
                GROUP BY
                    a2.ClientId,
                    a9.BrandProductId,
                    a2.SkuId,
                    a9.ProductDescription,
                    a1.Enabled,
                    a1.Suspended,
                    a1.Warning,
                    ur.last_60days,
                    ur.last_90days,
                    ur.old_90days
            ) as base_query"))
            ->setBindings([
                $clientId,
                $worker->WorkerId,
                $clientId,
                $this->microsoftData(),
                $clientId,
                ACTIVE,
                $req->ItemTechId
            ])->first();
            if ($subscriptionOverview) {
                $productId = $subscriptionOverview->SkuId;
                $userOverview = DB::connection($this->connection)
                                        ->table(DB::raw("($subquery) as ur"))
                                        ->select(DB::raw('ur.*,
                                            (ur.last_60days + ur.last_90days + ur.old_90days) AS Total')
                                        )->where(['SkuId' => '',
                                            'ClientId' => ''])
                                        ->setBindings([
                                                $clientId,
                                                $worker->WorkerId,
                                                $clientId,
                                                $this->microsoftData(),
                                                $productId,
                                                $clientId
                                        ])->first();
            }
            return [
                'SubscriptionOverview' => $subscriptionOverview,
                'userOverview' => $userOverview ?? null
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function getSubscriptionUserInfo($req) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $sort=getSorting($req->Sort, 'ExchangeLastActivityDate', 'asc');
            $orderClause = $sort['Column'] . ' ' . $sort['Value'] . ', UserPrincipalName_SipUser asc';
            $subquery = $this->userReportView($clientId, true)->toSql();
            $worker = $this->findMicrosoftWorker($clientId);
            $clientId = auth('api')->user()->userClientLink->ClientId;
            return DB::connection($this->connection)->table(DB::raw("($subquery) as usr"))
                                        ->selectRaw("usr.ClientId AS ClientId,
                                            usr.SkuId AS SkuId,
                                            usr.SkuPartNumber_SubsSku AS SkuPartNumber,
                                            usr.BrandProductId AS BrandProductId,
                                            if((ifnull(usr.ExchangeLastActivityDate,'2000-01-01') <=
                                                (cast(now() as date) + interval -(91) day)),1,0) AS old_90days,
                                            usr.ProductUserId AS ProductUserId,
                                            usr.UserPrincipalName_SipUser AS UserPrincipalName_SipUser,
                                            usr.JobTitle AS JobTitle,
                                            usr.SkuPartNumber_LicenseDetails AS SkuPartNumber_LicenseDetails,
                                            usr.ExchangeLastActivityDate AS ExchangeLastActivityDate,
                                            usr.OneDriveLastActivityDate AS OneDriveLastActivityDate,
                                            usr.SharePointLastActivityDate AS SharePointLastActivityDate,
                                            usr.TeamsLastActivityDate AS TeamsLastActivityDate,
                                            usr.YammerLastActivityDate AS YammerLastActivityDate"
                                        )->where('SkuId', '')
                                        ->where('ClientId', '')
                                        ->where(DB::raw('GREATEST(
                                                COALESCE(usr.LastLogin, "2000-01-01"),
                                                COALESCE(usr.ExchangeLastActivityDate, "2000-01-01"),
                                                COALESCE(usr.OneDriveLastActivityDate, "2000-01-01"),
                                                COALESCE(usr.SharePointLastActivityDate, "2000-01-01"),
                                                COALESCE(usr.TeamsLastActivityDate, "2000-01-01"),
                                                COALESCE(usr.YammerLastActivityDate, "2000-01-01"),
                                                COALESCE(usr.SkypeForBusinessLastActivityDate, "2000-01-01"))'
                                            ), '<=', '')
                                        ->whereNotNull('UserPrincipalName_SipUser')
                                        ->setBindings([
                                            $clientId,
                                            $worker->WorkerId,
                                            $clientId,
                                            $this->microsoftData(),
                                            $req->ProductId,
                                            $clientId,
                                            now('UTC')->subDays(91)
                                        ])
                                        ->orderByRaw($orderClause)
                                        ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Function to get Connector Details
     */
    private function connectorDetails($connectorName, $clientId) {
        return $this->sipClientTenant($clientId, $connectorName)
                ->first();
    }
     /**
     * Function to get Asset data of SNOW
     */
    private function getAssetList($req) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $assetsData = [];

            $connectorDetails = $this->getConnectorDetailsWithScheduler($req->connectorName, $clientId);
            $assetsData = $this->getAssetsData($req);

            return [
                'connectorDetails' => $connectorDetails,
                'data' => $assetsData
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * Function to get Connector Details with Scheduler
     */
    private function getConnectorDetailsWithScheduler($connectorName, $clientId) {
        try {
            $productMapping = [
                'servicenow' => PRODUCT_SNOW,
                'sentinelone' => PRODUCT_SENTINELONE,
                'jamfpro' => PRODUCT_JAMF,
                'intune' => PRODUCT_INTUNE,
                'crowdstrike' => PRODUCT_CROWDSTRIKE,
                'tanium' => PRODUCT_TANIUM,
                'tenable' => PRODUCT_TENABLE,
            ];

            if (array_key_exists($connectorName, $productMapping)) {
                $connectorDetails = $this->connectorDetails($productMapping[$connectorName], $clientId);
                $connectorDetails->schedulerData = $this->schedulerData($connectorDetails);
                return $connectorDetails;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * Function to get Assets Data
     */
    private function getAssetsData($req) {
        try {
            $connectorName = $req->connectorName;
            $dataMethods = [
                'servicenow' => 'serviceNowListing',
                'crowdstrike' => 'crowdStrikeReport',
                'tanium' => 'taniumReport',
                'tenable' => 'tenableReport'
            ];

            if (array_key_exists($connectorName, $dataMethods)) {
                return $this->{$dataMethods[$connectorName]}($req);
            }

            return null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }

    }
    /**
     * Function to get the Tanium report in detail based on the requested tab.
     * It checks the `TabName` in the request and maps it to the corresponding
     * method to retrieve the relevant report details (Hardware, Software, or Network).
     * If no matching tab is found, it returns null.
     */
    private function getTaniumReport($req) {
        try {
            $reportMethodMap = [
                "Hardware" => 'getTaniumHardwareDetails',
                "Software" => 'getTaniumSoftwareDetails',
                "Network" => 'getTaniumNetworkDetails'
            ];

            if (array_key_exists($req->TabName, $reportMethodMap)) {
                $methodToCall = $reportMethodMap[$req->TabName];
                return $this->$methodToCall($req);
            }

            return null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
