<?php

namespace App\Services\v8;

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
use App\Services\Traits\v8\ConnectorTrait;
use App\Models\SipIntegrationClient;
use App\Events\v8\ExportFiles;
use App\Jobs\v8\SystemAlert;
use Illuminate\Support\Facades\Log;
use App\Models\Alerts\Alert as Alerts;
use App\Factories\ConnectorFactory;
use App\Exceptions\CustomException;
use App\Models\DataSource;
use App\Repository\User\UserRepository;
use Illuminate\Database\QueryException;
use App\Models\User\User;
use App\Services\Traits\v8\AuthTrait;
use App\Services\Traits\v8\SystemUserTrait;
use  App\Services\v8\ConnectorReport;

class SubscriptionConnectors
{
    use ConnectorTrait, SystemUserTrait, AuthTrait;
    /**
     * connection name for sip database to distinguish database and user
     */
    protected $connection = 'mysql_sip';
    protected $apiDbName;
    private $userRepository;
    private $connectorReport;
    public function __construct()
    {
        $this->connectorReport = new ConnectorReport();
        $this->userRepository = new UserRepository();
        $this->apiDbName = config('database.connections.mysql.database');
    }

    public function getAction($methodName, $req)
    {
        switch ($methodName) {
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
            case 'createSubscriptionAssets':
                $response = $this->createSubscriptionAssets($req);
                break;
            case 'getUsers':
                $response = $this->getUsers($req);
                break;
            case 'getSchedulerInfo':
                $response = $this->getSchedulerInfo($req);
                break;
            default:
                $response = "Invalid method name";
                break;
        }

        return $response;
    }

    /**
     * Function to get the connector link
     */
    /**
     * Function to get the connector link
     */
    private function getConnectorLink($connector, $clientId = null)
    {
        // Use the factory to get the appropriate connector implementation
        $connectorInstance = ConnectorFactory::make($connector->ProductId);

        if ($connectorInstance instanceof \App\interfaces\ConnectorInterface) {
            $connector->PdfLink = $connectorInstance->getPdfLink();
            return $connectorInstance->getLoginUrl($clientId);
        }
    }


    /**
     * Function to get list of subcription connectors
     */
    private function productList($req)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            // Parse and set default sort data
            $sortData = array_filter((array)json_decode($req->Sort));
            if (!count($sortData)) {
                $sortData = ['ProductId' => 'asc'];
            }
            // Build the query with search input and sorting
            $connectorsListQuery = $this->sipClientTenant($clientId);
            //Implementing the sorting
            foreach ($sortData as $key => $value) {
                $connectorsListQuery->orderBy($key, $value);
            }
            // Get the results and enhance with additional data
            $connectorsList = $connectorsListQuery->get();
            foreach ($connectorsList as $connector) {
                $connector->schedulerData = $this->schedulerData($connector);
                $connector->Link = $this->getConnectorLink($connector, $clientId);
            }
            return $connectorsList;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function productDetails($req)
    {
        try {
            $modifiedData = new stdClass;
            if ($req->Name) {
                $scheduler = $this->getScheduler($req->GroupName, $req->Name);
                if ($scheduler) {
                    $modifiedData->Schedule = $this->determineSchedule($scheduler['Description']);
                    $modifiedData->NextRun = $this->getNextRunDate($scheduler['ScheduleExpression']);
                    $modifiedData->LastRun = $this->getLastRunDate($modifiedData->NextRun, $modifiedData->Schedule);
                }
            }
            return $modifiedData;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * Function to get Scheduler Data
     */
    private function getScheduler($groupName, $name)
    {
        try {
            return fetchEventBridgeScheduler($groupName, $name);
        } catch (AwsException $e) {
            if ($e->getAwsErrorCode() == "ResourceNotFoundException") {
                // keeping it null as scheduler not created when user is
                //created instead it is created when user clicks run now regular scheduler
                return null;
            }
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * function to determine the schedule type based on the description
     */
    private function determineSchedule($description)
    {
        $schedule = 'Yearly'; // Default value

        if (str_contains($description, 'OnDemand') || str_contains($description, 'Ondemand')) {
            $schedule = 'OnDemand';
        } elseif (str_contains($description, 'Weekly')) {
            $schedule = 'Weekly';
        } elseif (str_contains($description, 'Monthly')) {
            $schedule = 'Monthly';
        } elseif (str_contains($description, 'Daily')) {
            $schedule = 'Daily';
        } else {
            $schedule;
        }

        return $schedule;
    }

    /**
     * function to get the next run date based on the schedule expression
     */
    private function getNextRunDate($scheduleExpression)
    {
        $expression = str_replace(['cron(', ')'], ['', ''], $scheduleExpression);
        $lastWhiteSpace = strrpos($expression, ' ');
        return (new CronExpression(substr($expression, 0, $lastWhiteSpace)))
            ->getNextRunDate()
            ->format(Y_M_D_H_I_S);
    }

    /**
     * function to calculate the last run date based on the schedule type
     */
    private function getLastRunDate($nextRun, $schedule)
    {
        $date = Carbon::parse($nextRun);

        switch ($schedule) {
            case 'Weekly':
                $date->subWeek();
                break;
            case 'Monthly':
                $date->subMonth();
                break;
            case 'Daily':
                $date->subDay();
                break;
            case 'Yearly':
                $date->subYear();
                break;
            default:
                return null;
        }
        return $date->format('Y-m-d H:i:s');
    }

    /**
     * create asset for M365 as asset needs to be there to run scheduler
     * check if asset already exits if yes then dont create else create
     */
    private function createTechForM365($req)
    {
        try {
            $userId = $req->input('UserId');
            $this->initializeAuth($userId);
            $user = $this->getAuthenticatedUser();
            $addressBookId = AddressBook::where('LocationTypeId', $user->LocationTypeId)
                ->first()->AddressBookId;
            $deptLink = ClientDeptLink::where('ClientDeptLinkId', $user->ClientDeptLinkId)->first();
            $clientId = $user->userClientLink->ClientId;

            $defaults = new stdClass;
            $defaults->AddressBookId = $addressBookId;
            $defaults->DepartmentId = $deptLink->DepartmentId;

            // adding condition for auto creation of assets so that the custom request will be made
            if ($req->Auto) {
                $product = BrandProductMaster::find($req->BrandProductId);
                $assetArgs = [
                    'product' => $product,
                    'user' => $user,
                    'clientId' => $clientId,
                    'defaults' => $defaults,
                    'req' => $req,
                    'comment' =>  __('message.asset_created_from_SC')
                ];
                $this->prepareAssetRequest($assetArgs);
            }

            if ($userId) {
                $req->merge([
                    'Source' => SIP_SOURCE,
                    'AutoUserId' => $user->UserId,
                ]);
            }

            $assetCreated = Technology::createItemTech($req);
            // Integrate itemtechId in ScheduleName and OnDemandSchedule and insert there value in item tech table in sipIntegrationClient table
            if ($assetCreated) {
                $itemTechId = $assetCreated['ItemTechId'];
                $sipIntegrationData =   SipIntegrationClient::find($req->IntegrationClientId)
                    ->update([
                        'ItemTechId' => $itemTechId,
                        'ScheduleName' => DB::raw("CONCAT(ScheduleName, '_$itemTechId')"),
                        'OnDemandSchedule' => DB::raw("CONCAT(ScheduleName, '_od')")
                    ]);
                //Handling the Database failure
                if ($sipIntegrationData) {
                    return $itemTechId;
                } else {
                    throw new \Exception( //NOSONAR
                        __('message.something_went_wrong_please_try_again'),
                        Response::HTTP_UNPROCESSABLE_ENTITY
                    );
                }
            } else {
                throw new \Exception( //NOSONAR
                    __('message.something_went_wrong_please_try_again'),
                    Response::HTTP_UNPROCESSABLE_ENTITY
                );
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function checkAssetConnected($req)
    {
        try {
            $brandProductId = BrandProductMaster::where(['BrandId' => $req->BrandId, 'ProductId' => $req->ProductId])
                ->first()
                ->BrandProductId;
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

    /**
     * Function to get scheduler Data for the connector
     */
    public function schedulerData($connector)
    {
        $data = new \stdClass;
        $data->Name = $connector->ScheduleName;
        $data->GroupName = $connector->SchedulerGroup;
        $data->Regular = $this->productDetails($data);
        $data->Name = $connector->OnDemandScheduleName;
        $data->OnDemand = $this->productDetails($data);
        $data->SchedulerUserId = $this->getSchedularUser("UserId");
        return $data;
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
                return ALREADY_EXIST;
            } else {
                $data = insertConnectionData($clientId, $brandProduct, $clientLink);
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
                : throw new \Exception( //NOSONAR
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
            foreach ($request->data as $data) {
                $alertType = (array_key_exists('isEncryptedUserEmail', $data)
                    && $data['isEncryptedUserEmail'] === 'true')
                    ? Alerts::SUBSCRIPTION_CONNECTOR_ENCRYPTION
                    : Alerts::SUBSCRIPTION_CONNECTOR_FAILED;
                $clientId = $data['ClientId'];
                $userId = DB::table('UserClientLink')
                    ->where('ClientId', $clientId)
                    ->value('UserId');
                // Get the ConnectorName from the database
                $connectorName = DB::connection($this->connection)
                    ->table('SipIntegrationProduct')
                    ->where('BrandProductId', $data['BrandProductId'])
                    ->value('ProductDescription');
                SystemAlert::dispatch(
                    $clientId,
                    $userId,
                    $alertType,
                    null,
                    null,
                    null,
                    $connectorName,
                );
                getHelperFunctions()->logEmailSent('alertSourceType-connectorAlerts', $clientId, null);
            }

            return true;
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
                throw new \Exception( //NOSONAR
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

    protected function getUsers($req)
    {
        try {
            $clientId = $req->clientId;

            $userEmails = $this->userRepository->getActiveUserEmails($clientId);

            return $userEmails->isEmpty()
                ? __('message.no_active_user_found')
                : $userEmails;
        } catch (\Exception $e) {
            // Handle generic exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    private function getSchedulerInfo($req)
    {
        try {
            $clientId = $req->clientId;
            $userId = DB::table('UserClientLink')
                ->where('ClientId', $clientId)
                ->value('UserId');

            return [
                'userId' => $userId,
                'schedulerId' => $this->getSchedularUser("UserId"),
            ];
        } catch (\Exception $e) {
            // Handle generic exceptions
            throw new CustomException(
                $e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Retrieve connector details including BrandProductId and IntegrationClientId.
     *
     * @param  object  $req  The request object containing connectorName.
     * @return array         Associative array with BrandProductId and IntegrationClientId.
     * @throws CustomException
     */
    public function getConnectorDetails($req)
    {
        try {
            // Get the connector name from request
            $connectorName = strtolower($req->connectorName);
            $connectorDetails =  null;

            // Retrieve the client's ID from the authenticated user
            $clientId = auth('api')->user()->userClientLink->ClientId;

            // Get product and brand ID from configuration using the connector name
            $productId = config("connector.$connectorName.productId");
            $brandId = config("connector.$connectorName.brandId");

            // Fallbacks for missing configuration
            if (empty($productId) || empty($brandId)) {
                throw new CustomException("Invalid or missing configuration for connector: $connectorName");
            }

            // Retrieve the DataSourceId if request for AAD or ServiceNow or SentinelOne connector
            if (in_array($connectorName, ['aad', 'servicenow', 'sentinelone'])) {
                $sourceName = match ($connectorName) {
                    'aad' => DataSource::HARDWARE_DATASOURCE_NAME,
                    'servicenow' => DataSource::SERVICENOW_SOFTWARE_DATASOURCE_NAME,
                    'sentinelone' => DataSource::SENTINELONE_DATASOURCE_NAME,
                };

                $dataSourceId = optional(DataSource::where('SourceName', $sourceName)->first())->DataSourceId
                    ?? throw new CustomException("Invalid or missing configuration for connector: $connectorName");
            }

            // Get the BrandProductId using a helper function
            $brandProductId = retrieveBrandProduct($productId, $brandId)?->BrandProductId;

            // Fallback if BrandProductId is not found
            if (empty($brandProductId)) {
                throw new CustomException("Brand product not found for connector: $connectorName");
            }

            // Retrieve the IntegrationClientId
            $integrationClientId = $this->getConnectorIntegrationClientId(
                $clientId,
                $brandProductId
            );
            $itemTechId = $this->getConnectorItemTechId(
                $integrationClientId
            );

            // required on Frontend to show the connector link
            if ($connectorName != 'aad') {
                $connectorDetails =  $this->connectorReport->connectorDetails($connectorName, $clientId);
                $connectorDetails->schedulerData = $this->connectorReport->schedulerData($connectorDetails);
            }

            return [
                "BrandProductId" => $brandProductId,
                "IntegrationClientId" => $integrationClientId,
                "ItemTechId" => $itemTechId,
                "DataSourceId" => $dataSourceId ?? null,
                "connectorDetails" =>  $connectorDetails,
            ];
        } catch (\Exception $e) {
            // Rethrow as a custom exception
            throw new CustomException($e->getMessage());
        }
    }
}
