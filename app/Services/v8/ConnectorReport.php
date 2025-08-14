<?php

namespace App\Services\v8;

use App\Models\Technology\ItemTech;
use Illuminate\Support\Facades\DB;
use App\Services\Traits\v8\ConnectorTrait;
use App\Services\v8\SubscriptionConnectors;
use App\Repository\Connectors\MicrosoftRepository;
use App\Helper\DateHelper;
use Illuminate\Http\Request;
use App\Exceptions\CustomException;
use App\Services\Traits\v8\ConnectorReportTrait;
use App\Services\Traits\v8\AuthTrait;
use App\Rules\MicrosoftSubscriptionType;

class ConnectorReport extends SubscriptionConnectors {
    use ConnectorTrait, ConnectorReportTrait,AuthTrait;
    /**
     * connection name for sip database to distinguish database and user
     */
    protected $connection = 'mysql_sip';
    protected $apiDbName;
    protected $apiConnection = 'mysql';

    /**
     * MicrosoftRepository instance
     *
     * @var MicrosoftRepository
     */
    protected $microsoftRepository;

     /**
     * Date helper utility for formatting and manipulating dates.
     */
    protected $dateHelper;

     /**
     * The currently authenticated user or system user context.
     */
    protected $user;


    /**
     * The client ID associated with the current execution context.
     */
    protected $clientId;


    public function __construct() {
        $this->dateHelper = new DateHelper();
        $this->microsoftRepository = new MicrosoftRepository();
        $this->apiDbName = config('database.connections.mysql.database');
        $this->initializeAuth();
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
            case 'getSubscriptionProductInfo':
                $response = $this->getSubscriptionProductInfo($req);
                break;
            case 'getSubscriptionUserInfo':
                $response = $this->getSubscriptionUserInfo($req);
                break;
            case 'getAssetList':
                $response = $this->getAssetList($req);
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

    private function brandReport($req)
    {
        try {
            $itemTechId = $req->ItemTechId;
            $user = $this->getAuthenticatedUser();

            $subscriptionType = strtolower($req->SubscriptionType);

            $subscriptionStatus = $subscriptionType === MicrosoftSubscriptionType::PAID
                ? [ACTIVE, INACTIVE]
                : [INACTIVE];

            return $this->brandReportTrait(
                $user,
                $itemTechId,
                $subscriptionStatus
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }


    private function productReport($req)
    {
        try {
            $sort = getSorting($req->Sort, 'SkuId', 'asc');
            $itemTechId = $req->ItemTechId;
            $subscriptionType = strtolower($req->SubscriptionType);
            $brandProductId = $req->BrandProductId;
            $exportParam = isset($req->ExportParams) ? $req->ExportParams : [];
            return $this->productReportTrait(
                brandProductId: $brandProductId,
                itemTechId: $itemTechId,
                subscriptionType: $subscriptionType,
                sort: $sort,
                exportParam: $exportParam
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    private function userReport($req)
    {
        try {
            $sort = getSorting($req->Sort, 'SkuId', 'asc');
            $itemTechId = $req->ItemTechId;
            $subscriptionType = strtolower($req->SubscriptionType);
            $brandProductId = $req->BrandProductId;
            $exportParam = isset($req->ExportParams) ? $req->ExportParams : [];
            return $this->userReportTrait(
                brandProductId: $brandProductId,
                itemTechId: $itemTechId,
                subscriptionType: $subscriptionType,
                sort: $sort,
                exportParam: $exportParam
            );
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    private function getSubscriptionProductInfo($req)
    {
        try {
            $subscriptionType = strtolower($req->SubscriptionType);

            $itemTechId = $req->ItemTechId;
            $clientId = $this->getClientId();
            $subscriptionStatus = $subscriptionType === MicrosoftSubscriptionType::PAID
                ? [ACTIVE, INACTIVE]
                : [INACTIVE];

            // Create placeholders for the IN clause
            $statusPlaceholders = implode(',', array_fill(0, count($subscriptionStatus), '?'));

            $parentItemTechId = $this->getParentItemTechId($itemTechId);



            $workerId = $this->findMicrosoftWorker(
                clientId: $clientId,
                itemTechId: $parentItemTechId
            )?->WorkerId;

            $subquery = $this->userReportView(
                clientId: $clientId,
                subscriptionStatus: $subscriptionStatus,
                workerId: $workerId,
                itemTechId : $parentItemTechId
            )->toSql();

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
                    AND a2.SkuId in (select GuId from MicrosoftLicensingServicePlanReference where  Status IN ($statusPlaceholders))
                    AND a2.WorkerId = ".$workerId."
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
                $parentItemTechId,
                $clientId,
                $workerId,
                $clientId,
                $this->microsoftData($subscriptionStatus),
                $clientId,
                $subscriptionStatus,
                $itemTechId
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
                                                $parentItemTechId,
                                                $clientId,
                                                $workerId,
                                                $clientId,
                                                $this->microsoftData($subscriptionStatus),
                                                $productId,
                                                $clientId
                                        ])->first();
            }
            return [
                'SubscriptionOverview' => $subscriptionOverview,
                'userOverview' => $userOverview ?? null
            ];
        } catch (\Exception $e) {
           throw new CustomException($e->getMessage());
        }
    }

    private function getSubscriptionUserInfo($req)
    {
        try {
            $clientId = $this->getClientId();
            $subscriptionType = strtolower($req->SubscriptionType);
            $itemTechId = $this->getParentItemTechId($req->ItemTechId);
            $subscriptionStatus = $subscriptionType === MicrosoftSubscriptionType::PAID
                ? [ACTIVE, INACTIVE]
                : [INACTIVE];
            // Determine sorting logic
            $sort = getSorting($req->Sort, 'ExchangeLastActivityDate', 'asc');
            $orderClause = $sort['Column'] . ' ' . $sort['Value'] . ', UserPrincipalName_SipUser asc';

            // Retrieve Microsoft worker details
            $workerId = $this->findMicrosoftWorker(
                clientId : $clientId,
                itemTechId : $itemTechId)?->WorkerId;

            // Subquery for user report view
            $subquery = $this->userReportView(
                clientId : $clientId,
                subscriptionStatus : $subscriptionStatus,
                workerId : $workerId,
                itemTechId : $itemTechId,
                fromDasboard : true
            )->toSql();



            // Current UTC time
            $now = $this->dateHelper::now();

            // Activity logic: Determine the most recent activity date
            $activityLogic = 'GREATEST(
                COALESCE(usr.LastLogin, "2000-01-01"),
                COALESCE(usr.ExchangeLastActivityDate, "2000-01-01"),
                COALESCE(usr.OneDriveLastActivityDate, "2000-01-01"),
                COALESCE(usr.SharePointLastActivityDate, "2000-01-01"),
                COALESCE(usr.TeamsLastActivityDate, "2000-01-01"),
                COALESCE(usr.YammerLastActivityDate, "2000-01-01"),
                COALESCE(usr.SkypeForBusinessLastActivityDate, "2000-01-01")
            )';

            // Bindings for the query
            $bindings = [
                $clientId,
                $itemTechId,
                $clientId,
                $workerId,
                $clientId,
                $this->microsoftData($subscriptionStatus),
                $req->ProductId,
                $clientId
            ];

            // Use the repository to get the data
            $res = $this->microsoftRepository->getSubscriptionUserData(
                $subquery,
                $activityLogic,
                $orderClause,
                $bindings,
                $req->Category,
                $now,
                $req->PerPage ?: ItemTech::PAGE_COUNT_10
            );

            if ($res->isEmpty()) {
                return  __('message.no_data_subscription');
            }
            return $res;
        } catch (\Exception $e) {
           throw new CustomException($e->getMessage());
        }
    }

    /**
     * Function to get Connector Details
     */
    protected function connectorDetails($connectorName, $clientId) {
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
           throw new CustomException($e->getMessage());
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
           throw new CustomException($e->getMessage());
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
           throw new CustomException($e->getMessage());
        }
    }

    public function getConnectorTabCounts(Request $req) {
        try {
            $connectorName = strtolower($req->connectorName);
            $clientId = $this->getClientId();
            $brandProductId = $this->getBrandProductIdForConnector($connectorName);

            return DB::connection($this->connection)
            ->table('SipIntegrationClient')
            ->select('ClientId', 'BrandProductId', 'ItemTechId')
            ->where([
                ['ClientId', '=', $clientId],
                ['BrandProductId', '=', $brandProductId],
                ['ProductTenantId', '<>', ''],
                ['Status', '=', ACTIVE],
            ])
            ->get();
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }
}
