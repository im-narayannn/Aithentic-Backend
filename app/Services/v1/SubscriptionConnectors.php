<?php

namespace App\Services\v1;

use App\Models\Address\AddressBook;
use App\Models\ClientDeptLink;
use App\Models\Technology\BrandProductMaster;
use App\Models\Technology\ItemTech;
use Aws\Exception\AwsException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;
use Cron\CronExpression;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Storage;
use App\Models\Technology\TechGroupTechTypeLink;
use App\Models\Technology\TechGroupTypeTechAttrbuteLink;
use App\Models\Technology\TechTypeTechAttributeLink;
use App\Services\Traits\v1\ConnectorTrait;
use App\Models\SipIntegrationClient;
use App\Models\Alerts\Alert;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use App\Events\v1\ExportFiles;

class SubscriptionConnectors
{
    use ConnectorTrait;
    /**
     * connection name for sip database to distinguish database and user
     */
    protected $connection = 'mysql_sip';
    protected $apiDbName;
    public function __construct()
    {
        $this->apiDbName = config('database.connections.mysql.database');
    }

    public function getAction($methodName, $req)
    {
        switch($methodName){
            case 'productList':
                $response = $this->productList($req);
                break;
            case 'productDetails':
                $response = $this->productDetails($req);
                break;
            case 'createTechForM365':
                $response = $this->createTechForM365($req);
                break;
            case 'checkAssetConnected':
                $response = $this->checkAssetConnected($req);
                break;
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
            case 'createNewConnection':
                $response = $this->createNewConnection($req);
                break;
            case 'updateNewConnection':
                $response = $this->updateNewConnection($req);
                break;
            case 'connectorAlerts':
                $response = $this->connectorAlerts($req);
                break;
            case 'connectorStatus':
                $response = $this->connectorStatus($req);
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


    /**
     * Function to get list of subcription connectors
    */
    private function productList($req)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $s3 = Storage::disk(S3_PUBLIC_BUCKET);
            $sortData = array_filter((array)json_decode($req->Sort));
            //Default sorting
            if(!count($sortData)){
                $sortData = ['ProductId' => 'asc'];
            }
            $connectorsListQuery = $this->sipClientTenant()
                                ->where('a1.ClientId', $clientId)
                                ->when($req->SearchInput,
                                        fn($q) => $q->where('ProductId', 'like', "%{$req->SearchInput}%")
                                      );
            // $connectorsListQuery = DB::connection($this->connection)->table('v_SipClientTenant')
            //     ->where('ClientId', auth('api')->user()->userClientLink->ClientId)
            //     ->when($req->SearchInput, fn($q) => $q->where('ProductId', 'like', "%{$req->SearchInput}%"));
            //Implementing the sorting
            foreach($sortData as $key => $value) {
                $connectorsListQuery->orderBy($key, $value);
            }
            $connectorsList = $connectorsListQuery->get();
            foreach ($connectorsList as $connector) {
                $connector->schedulerData = $this->schedulerData($connector);
                if($connector->ProductId == PRODUCT_M365 ) {
                    $connector->Link = config('app.m365_login_url');
                } elseif ($connector->ProductId == PRODUCT_GWS){
                    $connector->Link = config('app.gws_login_url');
                } elseif ($connector->ProductId == PRODUCT_AWS) {
                    $connector->PdfLink = $s3->url('AWS-Connector.pdf');
                    $replace = ['CLIENT_ID', 'PROJECT_ENVIRONMENT'];
                    $withReplace = [$clientId , config('app.instance')];
                    $connector->Link = str_replace($replace, $withReplace, config('app.aws_login_url'));
                } elseif($connector->ProductId == PRODUCT_SNOW){
                    $connector->Link = config('app.snow_login_url');
                }elseif($connector->ProductId == PRODUCT_SENTINELONE) {
                    $connector->Link = config('app.sentinelone_login_url');
                }
            }
            return $connectorsList;
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function productDetails($req)
    {
        try {
            $modifiedData = new stdClass;
            if ($req->Name) {
                try {
                    $scheduler = fetchEventBridgeScheduler($req->GroupName, $req->Name);
                } catch (AwsException $e) {
                    if ($e->getAwsErrorCode() == "ResourceNotFoundException") {
                        $scheduler = null; // keeping it null as scheduler not created when user is created instead it is created when user clicks run now/ regular scheduler
                    }
                }
                if ($scheduler) {
                    if (str_contains($scheduler['Description'], 'OnDemand') || str_contains($scheduler['Description'], 'Ondemand')) {
                        $schedule = 'OnDemand';
                    } elseif (str_contains($scheduler['Description'], 'Weekly')) {
                        $schedule = 'Weekly';
                    } elseif (str_contains($scheduler['Description'], 'Monthly')) {
                        $schedule = 'Monthly';
                    } elseif (str_contains($scheduler['Description'], 'Daily')) {
                        $schedule = 'Daily';
                    } else {
                        $schedule = 'Yearly';
                    }
                    $expression = str_replace(['cron(', ')'], ['', ''], $scheduler['ScheduleExpression']);
                    $lastWhiteSpace = strrpos($expression, ' ');
                    $modifiedData->NextRun = (new CronExpression(substr($expression, 0, $lastWhiteSpace)))->getNextRunDate()->format('Y-m-d H:i:s');
                    if ($schedule == 'Weekly') $modifiedData->LastRun = Carbon::parse($modifiedData->NextRun)->subWeek()->format('Y-m-d H:i:s');
                    if ($schedule == 'Monthly') $modifiedData->LastRun = Carbon::parse($modifiedData->NextRun)->subMonth()->format('Y-m-d H:i:s');
                    if ($schedule == 'Daily') $modifiedData->LastRun = Carbon::parse($modifiedData->NextRun)->subDay()->format('Y-m-d H:i:s');
                    if ($schedule == 'Yearly') $modifiedData->LastRun = Carbon::parse($modifiedData->NextRun)->subYear()->format('Y-m-d H:i:s');
                    $modifiedData->Schedule = $schedule;
                }
            }

            return $modifiedData;
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create asset for M365 as asset needs to be there to run scheduler
     * check if asset already exits if yes then dont create else create
     */
    private function createTechForM365($req)
    {
        try {
            $user = auth('api')->user();
            $addressBookId = AddressBook::where('LocationTypeId', $user->LocationTypeId)
                            ->first()->AddressBookId;
            $deptLink = ClientDeptLink::where('ClientDeptLinkId', auth('api')->user()->ClientDeptLinkId)->first();
            $product = BrandProductMaster::find($req->BrandProductId);
            $countTech = ItemTech::where('ClientId', $user->userClientLink->ClientId)->count();
            $lifeCycleStatus = DB::table('LifeCycleStatus')
                                ->where(
                                        [
                                            'TechTypesId' => $product->TechTypesId,
                                            'LifeCycleStatus' => ACTIVE
                                        ])->first();
            // adding condition for auto creation of assets so that the custom request will be made
            if($req->Auto) {
                // global data associated
                // with tech type only
                $techAttributes = TechTypeTechAttributeLink::with('techAttribute')
                ->where(['TechTypesId' => $product->TechTypesId])
                ->whereHas('techAttribute', fn ($q) => $q->where('TechAttributesStatus', 'Active'))
                ->pluck('TechAttributeId')->toArray();
                // global data associated
                // with tech group and tech type
                $techGroupLinkId = TechGroupTechTypeLink::where([
                    'TechGroupId' => $product->TechGroupId,
                    'TechTypesId' => $product->TechTypesId
                ])->first();
                if ($techGroupLinkId) {
                    $groupAndTypeLinkedAttributes = TechGroupTypeTechAttrbuteLink::with('techAttribute')
                        ->where(
                                ['TechGroupTypeId' => $techGroupLinkId->TechGroup_TechType_LinkId,
                                'Status' => 'Active']
                                )
                        ->whereHas('techAttribute', fn ($q) => $q->where('TechAttributesStatus', 'Active'))
                        ->pluck('TechAttributeId')->toArray();
                }
                $attributes = array_fill_keys(array_map(function ($value) {
                                return 'DYNA_' . $value;
                            },
                            array_merge($techAttributes, isset($groupAndTypeLinkedAttributes)
                            ? $groupAndTypeLinkedAttributes
                            : [])
                        ), '');
                $req->merge([
                        'TechTypesId' => $product->TechTypesId,
                        'TechGroupId' => $product->TechGroupId,
                        'BrandId' => $product->BrandId,
                        'AddressBookId' => $addressBookId,
                        'DepartmentId' => $deptLink->DepartmentId,
                        'UserId' => $user->UserId,
                        'AssetId' => $user->userClientLink->ClientId . '-' . ($countTech + 2),
                        'LifeCycleStatusId' => $lifeCycleStatus->LifeCycleStatusId,
                        'Type' => 'Save',
                        'ItemTechDocLink' => [],
                        'ClientId' => $user->userClientLink->ClientId,
                        'BudgetCurrencyID' => 1,
                        'ActualPaymentCurrencyID' => 1,
                        'Comment' => __('message.asset_created_from_SC'),
                        ...$attributes
                    ]);
            }

            $assetCreated = Technology::createItemTech($req);
            // Integrate itemtechId in ScheduleName and OnDemandSchedule and insert there value in item tech table in sipIntegrationClient table
            if ($assetCreated) {
                $itemTechId =$assetCreated['ItemTechId'];
                $sipIntegrationData =   SipIntegrationClient::find($req->IntegrationClientId)
                ->update([
                    'ItemTechId' => $itemTechId,
                    'ScheduleName' => DB::raw("CONCAT(ScheduleName, '_$itemTechId')"),
                    'OnDemandSchedule' => DB::raw("CONCAT(ScheduleName, '_od')")
                ]);
                //Handling the Database failure
                if($sipIntegrationData) {
                    return $itemTechId;
                } else {
                    throw new \Exception( //NOSONAR
                        __('message.something_went_wrong_please_try_again'),
                        Response::HTTP_UNPROCESSABLE_ENTITY
                    );
                }
            } else {
                throw new \Exception(
                                    __('message.something_went_wrong_please_try_again'),
                                    Response::HTTP_UNPROCESSABLE_ENTITY
                                );
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function checkAssetConnected($req)
    {
        try {
            $brandProductId = BrandProductMaster::where(['BrandId' => $req->BrandId, 'ProductId' => $req->ProductId])->first()->BrandProductId;
            $connection = DB::connection($this->connection)->table('SipIntegrationClient')
                ->where('ClientId', auth('api')->user()->userClientLink->ClientId)
                ->where('ProductTenantId', '<>', '')
                ->where('BrandProductId', $brandProductId)
                ->where('Status', '<>', ItemTech::DELETED)
                ->count();
            $assetsList = DB::table('ItemTech')
                ->where('ClientId', auth('api')->user()->userClientLink->ClientId)
                ->where('BrandProductId', $brandProductId)
                ->where('ItemTechStatus', '<>', ItemTech::DELETED)
                ->count();

            return (object)[
                'Exists' => $connection && $assetsList == 1
            ];
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function brandReport()
    {
        try {
            $user = auth('api')->user();
            return $this->brandReport($user);
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function productReport($req)
    {
        try {
            $sort = getSorting($req->Sort, 'SkuId', 'asc');
            $this->productReport($req, $sort);
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function userReport($req)
    {
        try {
            $sort=getSorting($req->Sort, 'SkuId', 'asc');
            return $this->userReport($req, $sort);
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function getSubscriptionInfo($req)
    {
        try {
            $user = auth('api')->user();
            return DB::connection($this->connection)->table('v_brand_report')
                                        ->where('ItemTechId', $req->ItemTechId)
                                        ->where(
                                            ['SipClientId' => $user->userClientLink->ClientId,
                                            'TechClientId' => $user->userClientLink->ClientId,
                                            'Brand' => 'Microsoft Corporation',
                                            'ProductId' => 'M365'
                                        ])
                                        ->selectRaw('
                                            v_brand_report.*,
                                            ROUND((sum_old_90days /
                                                     sum_total_last_90days) * 100,2) AS inactive_percentage
                                        ')
                                        ->first();
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function getSubscriptionProductInfo($req)
    {
        try {
            $subscritptionOverview = DB::connection($this->connection)
                                        ->table('SipPrepaidUnit as a1')
                                        ->join('SipSubscriptionSku as a2', 'a1.SubscriptionSkuId', '=', 'a2.SubscriptionSkuId')
                                        ->leftJoin($this->apiDbName.'.BrandProductMaster as a9', 'a2.SkuId', '=', 'a9.ProductId')
                                        ->leftJoin($this->apiDbName.'.ItemTech as a3', function($join) {
                                            $join->on('a2.ClientId', '=', 'a3.ClientId')
                                                ->on('a3.BrandProductId', '=', 'a9.BrandProductId')
                                                ->where('a3.ItemTechStatus', 'Active');
                                        })
                                        ->leftJoin($this->apiDbName.'.TechCostItemTechLink as a4', 'a4.ItemTechId', '=', 'a3.ItemTechId')
                                        ->leftJoin($this->apiDbName.'.TechCost as a5', 'a4.TechCostId', '=', 'a5.TechCostId')
                                        ->leftJoin($this->apiDbName.'.CostType as a6', 'a5.CostTypeId', '=', 'a6.CostTypeId')
                                        ->leftJoin($this->apiDbName.'.PaymentType as a7', 'a5.PaymentTypeId', '=', 'a7.PaymentTypeId')
                                        ->leftJoin($this->apiDbName.'.PaymentPeriod as a8', 'a5.PaymentPeriodId', '=', 'a8.PaymentPeriodId')
                                        ->leftJoin('MicrosoftLicensingServicePlanReference as a10', 'a10.GuId', '=', 'a2.SkuId')
                                        ->leftJoin('v_user_report as ur', function ($join) {
                                            $join->on('ur.ClientId', '=', 'a2.ClientId')
                                            ->on('ur.BrandProductId', '=', 'a9.BrandProductId')
                                            ->on('ur.SkuId', '=', 'a2.SkuId');
                                        })
                                        ->where('a10.Status', 'Active')
                                        ->where('a3.ItemTechId', $req->ItemTechId)
                                        ->where('a2.ClientId', auth('api')->user()->userClientLink->ClientId)
                                        ->selectRaw(
                                            'a2.ClientId as ClientId,
                                            a10.ProductDisplayName as SkuPartNumber,
                                            a2.SkuId as SkuId,
                                            a1.Enabled as Enabled,
                                            a1.Suspended as Suspended,
                                            a1.Warning as Warning,
                                            a3.ItemTechId as ItemTechId,
                                            a3.AssetId as AssetId,
                                            a5.BudgetPaymentValue as BudgetPayment,
                                            a6.CostTypeName as CostType,
                                            a7.PaymentTypeName as PaymentType,
                                            a8.PaymentPeriodName as PaymentPeriod,
                                            ROUND(
                                                (
                                                    ur.old_90days / (ur.last_60days + ur.last_90days + ur.old_90days)
                                                ) * 100,
                                                2
                                            ) AS inactive_percentage
                                        ')
                                        ->first();
            if($subscritptionOverview) {
                $productId = $subscritptionOverview->SkuId;
            $userOverview = DB::connection($this->connection)->table('v_user_report as ur')
                                        ->where('SkuId', $productId)
                                        ->where('ClientId', auth('api')->user()->userClientLink->ClientId)
                                        ->selectRaw('
                                            ur.*,
                                            (ur.last_60days + ur.last_90days + ur.old_90days) AS Total
                                        ')
                                        ->first();
            }
            return [
                'SubscritptionOverview' => $subscritptionOverview,
                'userOverview' => $userOverview ?? null
            ];
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function getSubscriptionUserInfo($req)
    {
        try {
            $sort=getSorting($req->Sort, 'ExchangeLastActivityDate', 'asc');
            $orderClause = $sort['Column'] . ' ' . $sort['Value'] . ', UserPrincipalName_SipUser asc';
            return DB::connection($this->connection)->table('v_user_report_90_days')
                                        ->where('SkuId', $req->ProductId)
                                        ->where('ClientId', auth('api')->user()->userClientLink->ClientId)
                                        ->orderByRaw($orderClause)
                                        ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * Function to get scheduler Data for the connector
     */
    private function schedulerData($connector)
    {
        $data = new \stdClass;
        $data->Name = $connector->ScheduleName;
        $data->GroupName = $connector->SchedulerGroup;
        $data->Regular = $this->productDetails($data);
        $data->Name = $connector->OnDemandScheduleName;
        $data->OnDemand = $this->productDetails($data);
        return $data;
    }
    /**
     * Function to get Connector Details
     */
    private function connectorDetails($connectorName,$clientId)
    {
        return $this->sipClientTenant()
                ->where('ProductId', $connectorName)
                ->where('a1.ClientId', $clientId)
                ->first();
    }
     /**
     * Function to get Asset data of SNOW
     */
    private function getAssetList($req)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $assetsData = [];
            if ($req->connectorName == 'servicenow') {
                // serviceNowListing function is defined in the AssetTrait for getting SNow asset listing
                $assetsData = $this->serviceNowListing($req->PerPage);
                $connectorDetails = $this->connectorDetails(PRODUCT_SNOW,$clientId);
                // adding schedulerData in Connector details
                $connectorDetails->schedulerData =  $this->schedulerData($connectorDetails);
            }
            elseif($req->connectorName == 'sentinelone'){
                $connectorDetails = $this->connectorDetails(PRODUCT_SENTINELONE,$clientId);
                // adding schedulerData in Connector details
                $connectorDetails->schedulerData =  $this->schedulerData($connectorDetails);
                $assetsData= null;
            }
            return [
                'connectorDetails' => $connectorDetails,
                'data' => $assetsData
            ];
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
    * Function to create New Connection
    */
    private function createNewConnection($req)
    {
        try {
            $user = auth('api')->user();
            $clientId = $req->ClientId;
            $productId = $req->BrandProductId;
            $clientLink = $user->userClientLink;
            // Convert the single ID into an array
            $brandProduct = [
                ['BrandProductId' => $productId]
            ];
            $existingConnector = SipIntegrationClient::where('ClientId', $clientId)
                ->where('BrandProductId', $productId)
                ->where('ProductTenantId', '')
                ->first();
            if ($existingConnector) {
                throw new \Exception(
                 __('message.please_create_the_existing_connection_first'), Response::HTTP_INTERNAL_SERVER_ERROR);
            } else{
                $data = insertConnectionData($clientId,$brandProduct, $user,$clientLink);
                return  $data[0]->IntegrationClientId;
            }
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }

    }
    /**
    * Function to Delete New Connection
    */
    private function updateNewConnection($req)
    {
        try {
            $res = SipIntegrationClient::where('IntegrationClientId', $req->IntegrationClientId)
            ->update(['ProductTenantId' => '', 'Token' => null]);
            return $res ? $res
                : throw new \Exception(//NOSONAR
                    __('message.something_went_wrong_please_try_again'),
                    Response::HTTP_INTERNAL_SERVER_ERROR
                );
        } catch (\Exception $e) {
           throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * Function to get connectors alerts
    */
    private function connectorAlerts($request)
    {
        try {
            // Get the alert template from the database
            $template = DB::table('AlertTemplate')
                ->where('AlertTemplateId', Alert::SUBCRIPTION_CONNECTOR)
                ->first();
            $alertsToInsert = [];

            foreach ($request->data as $data) {
                $clientId = $data['ClientId'];

                // Get the ConnectorName from the database
                $connectorName = DB::connection($this->connection)
                    ->table('SipIntegrationProduct')
                    ->where('BrandProductId', $data['BrandProductId'])
                    ->value('ProductDescription');
                // Get the User IDs of Admin and Subscriber of respective Client
                $users = UserClientLink::join('UserRoleLink', 'UserClientLink.UserId', '=', 'UserRoleLink.UserId')
                    ->join('User as u', 'UserClientLink.UserId', '=', 'u.UserId')
                    ->where('UserClientLink.clientId', $clientId)
                    ->whereIn('UserRoleLink.RoleId', [UserRole::ADMIN, UserRole::ENDUSERSUBSCRIBER])
                    ->where('u.UserStatus', 'Active')
                    ->pluck('UserClientLink.UserId')
                    ->toArray();

                foreach ($users as $userId) {
                    $alertsToInsert[] = [
                        'ClientId' => $clientId,
                        'UserId' => $userId,
                        'EntityId' => 0,
                        'AlertType' => 'System',
                        'Content' => str_replace('<ConnectorName>', $connectorName, $template->TemplateDesc),
                        'AlertSourceTypeId' => Alert::CONNECTOR
                    ];
                }
            }

            if (!empty($alertsToInsert)) {
                // Insert all alerts
                $alertRes = Alert::insert($alertsToInsert);
            }

            return $alertRes ? $alertRes : throw new \Exception(
                // NOSONAR
                __('message.alert_insert_failed'),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
     /**
     * Function to get real time status of subcription connectors
    */
    public function connectorStatus($req)
    {
        try {
            // Collect all clientIds and BrandProductIds from the request
            $clientIds = array_column($req->Data, 'ClientId');
            $brandProductIds = array_column($req->Data, 'BrandProductId');

            // Check if all clientIds exist in the UserClientLink table
            $existingClientIds = DB::table("UserClientLink")
                ->whereIn("ClientId", $clientIds)
                ->pluck("ClientId")
                ->toArray();

            // Check if all BrandProductIds exist in the SipIntegrationProduct table
            $existingBrandProductIds = DB::connection('mysql_sip')->table('SipIntegrationProduct')
                ->whereIn('BrandProductId', $brandProductIds)
                ->pluck('BrandProductId')
                ->toArray();

            // Find those clientIds and BrandProductIds that does not exist
            $invalidClientIds = array_diff($clientIds, $existingClientIds);
            $invalidBrandProductIds = array_diff($brandProductIds, $existingBrandProductIds);

            if (!empty($invalidClientIds) || !empty($invalidBrandProductIds)) {
                throw new \Exception(
                    __('message.invalid', [
                        'name' => 'Client IDs: '
                                . implode(', ', $invalidClientIds) .
                                ' or Brand Product IDs: ' .
                                implode(', ', $invalidBrandProductIds)
                    ]),
                    Response::HTTP_INTERNAL_SERVER_ERROR
                );
            }

            // All checks passed, proceed with broadcasting the event
            foreach ($req->Data as $data) {
                $user = DB::table('UserClientLink')->where("ClientId", $data['ClientId'])->first();
                broadcast(new ExportFiles(SUBSCRIPTION_CONNECTOR, (object)$req->all(), $user, SUBSCRIPTION_CONNECTOR, null, $data));
            }

            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get list of products
     * that does not have
     * assets created for M365/Azure
     */
    private function getNotCreatedM365Products()
    {
        try {
            return DB::connection('mysql_sip')
                ->table('SipSubscriptionSku as s1')
                ->join($this->apiDbName.'.BrandProductMaster as b1', 'b1.ProductId', 's1.SkuId')
                ->leftJoin($this->apiDbName.'.ItemTech as i1', 'i1.BrandProductId', 'b1.BrandProductId')
                ->where('s1.ClientId', auth('api')->user()->userClientLink->ClientId)
                ->whereNull('i1.BrandProductId')
                ->select('b1.BrandProductId', 'b1.ProductId')->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
