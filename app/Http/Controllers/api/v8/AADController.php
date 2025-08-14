<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Jobs\v8\Exports\ExportFilesJob;
use App\Services\v8\Resolver\AADServiceResolver;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use InvalidArgumentException;

class AADController extends Controller
{
    /**
     * @var object
     */
    private $startExecutionTime;

    /**
     * @var array
     */
    private $response;

    /**
     * @var string
     */
    private $message;

    private const VALIDATION_REQUIRED_STRING = 'required|string';

    protected AADServiceResolver $aadServiceResolver;

    private const ASSET_TAB_METHODS = [
        'hardware' => 'get{ConnectorName}HardwareDetails',
        'software' => 'get{ConnectorName}SoftwareDetails',
        'network' => 'get{ConnectorName}NetworkDetails',
        'devices' => 'get{ConnectorName}DeviceDetails',
    ];

    private const CONNECTOR_TYPES = [
        'servicenow' => 'ServiceNow',
        'tanium' => 'Tanium',
        'aad'  => 'AAD',
        'intune' => 'Intune',
        'crowdstrike' => 'CrowdStrike',
        'sentinelone' => 'SentinelOne',
    ];

    /**
     * This used to initialize the initial objects
     *
     */
    public function __construct(AADServiceResolver $aadServiceResolver)

    {
        $this->aadServiceResolver = $aadServiceResolver;
        $this->startExecutionTime = microtime(true);
    }

    public function getAssetListing(Request $request)
    {
        $request->validate([
           'connectorName' => self::VALIDATION_REQUIRED_STRING,
            'itemTechId' => 'required|integer',
        ]);
        try {

            $service = $this->aadServiceResolver->resolve($request->input('connectorName'));

            $this->response = $service->getAssetListing($request);
            $this->message = __('message.fetched_successfully', ['name' => 'Asset Listing']);
            return $this->sendResponse(
                message :$this->message,
                status_code : Response::HTTP_OK,
                data : $this->response,
                executionTime : $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getAssetDetails(Request $request)
    {
        $validated = $request->validate([
            'connectorName' => self::VALIDATION_REQUIRED_STRING,
            'tabName' => self::VALIDATION_REQUIRED_STRING,
        ]);
        try {
            $connectorName = strtolower($validated['connectorName']);
            $tabName = strtolower($validated['tabName']);

            $this->validateAssetDetailsInputs($connectorName, $tabName);

            $service = $this->aadServiceResolver->resolve($connectorName);
            $method = $this->buildAssetDetailsServiceMethod($connectorName, $tabName);

            $this->response =  $service->$method($request);

            return $this->sendResponse(
                message: __('message.fetched_successfully', ['name' => 'Asset Details']),
                status_code: Response::HTTP_OK,
                data: $this->response,
                executionTime: $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (InvalidArgumentException $e) {
            return $this->sendError($e->getMessage(), $e->getCode());
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Validate the provided connector and tab names.
     *
     * @param string $connectorName
     * @param string $tabName
     * @throws InvalidArgumentException
     */
    private function validateAssetDetailsInputs(string $connectorName, string $tabName): void
    {
        if (!array_key_exists($tabName, self::ASSET_TAB_METHODS)) {
            throw new InvalidArgumentException(
                __('message.invalid_request', ['name' => 'Tab Name']),
                Response::HTTP_BAD_REQUEST
            );
        }

        if (!array_key_exists($connectorName, self::CONNECTOR_TYPES)) {
            throw new InvalidArgumentException(
                __('message.invalid_request', ['name' => 'Connector Name']),
                Response::HTTP_BAD_REQUEST
            );
        }
    }

    /**
     * Build the service method name based on connector and tab.
     *
     * @param string $connectorName
     * @param string $tabName
     * @return string
     */
    private function buildAssetDetailsServiceMethod(string $connectorName, string $tabName): string
    {
        $connector = self::CONNECTOR_TYPES[$connectorName];
        $methodTemplate = self::ASSET_TAB_METHODS[$tabName];
        return str_replace('{ConnectorName}', $connector, $methodTemplate);
    }


    public function downloadInstaller(Request $req)
    {
        try {
            $service = $this->aadServiceResolver->resolve($req->input('connectorName'));

            $this->response = $service->downloadInstaller($req);
            $this->message = __('message.downloaded_successfully', ['name' => 'Installer']);
            return $this->sendResponse(
                message :$this->message,
                status_code : Response::HTTP_OK,
                data : $this->response,
                executionTime : $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getSmartCreatedAssets(Request $req) {
        try {
            $service = $this->aadServiceResolver->resolve($req->input('connectorName'));
            if ($req->has('Export') && $req->Export) {
                $user = auth('api')->user();
                $clientId = $user->userClientLink->ClientId;
                $req->merge([
                    'ClientId' => $clientId,
                    'UserId' => $user->UserId,
                ]);
                ExportFilesJob::dispatch(
                    AIDENTIFY_SMART_CREATED_ASSETS,
                    (object) $req->all(),
                    $user
                );
                $this->message = __('message.file_being_prepared');
            } else {
                $this->response = $service->getSmartCreatedAssets($req);
                $this->message = __('message.fetched_successfully', ['name' => 'AAD Smart Created Assets']);
            }
            return $this->sendResponse(
                message: $this->message,
                status_code : Response::HTTP_OK,
                data : $this->response,
                executionTime : $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getCVESoftwareData(Request $req) {
        try {
            $service = $this->aadServiceResolver->resolve($req->input('connectorName'));
            if ($req->has('Export') && $req->Export) {
                $user = auth('api')->user();
                $clientId = $user->userClientLink->ClientId;
                $req->merge([
                    'ClientId' => $clientId,
                    'UserId' => $user->UserId,
                ]);
                ExportFilesJob::dispatch(
                    AIDENTIFY_CVE_BY_SOFTWARE,
                    (object) $req->all(),
                    $user
                );
                $this->message = __('message.file_being_prepared');
            } else {
                $this->response = $service->getCVESoftwareData($req);
                $this->message = __('message.fetched_successfully', ['name' => 'CVE Software Data']);
            }
            return $this->sendResponse(
                message: $this->message,
                status_code : Response::HTTP_OK,
                data : $this->response,
                executionTime : $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getCVEComputerData(Request $req) {
        try {
            $service = $this->aadServiceResolver->resolve($req->input('connectorName'));
            if ($req->has('Export') && $req->Export) {
                $user = auth('api')->user();
                $clientId = $user->userClientLink->ClientId;
                $req->merge([
                    'ClientId' => $clientId,
                    'UserId' => $user->UserId,
                ]);
                ExportFilesJob::dispatch(
                    AIDENTIFY_CVE_BY_COMPUTER,
                    (object) $req->all(),
                    $user
                );
                $this->message = __('message.file_being_prepared');
            }
            else {
                $this->response = $service->getCVEComputerData($req);
                $this->message = __('message.fetched_successfully', ['name' => 'CVE Computer Data']);
            }
            return $this->sendResponse(
                message: $this->message,
                status_code : Response::HTTP_OK,
                data : $this->response,
                executionTime : $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getUnmatchableAssets(Request $req) {
        try {
            $service = $this->aadServiceResolver->resolve($req->input('connectorName'));
            $this->response = $service->getUnmatchableAssets($req);
            return $this->sendResponse(
                message: __('message.fetched_successfully', ['name' => 'AAD Unmatchable Assets']),
                status_code : Response::HTTP_OK,
                data : $this->response,
                executionTime : $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getUnmatchableDrilldownAssets(Request $req) {
        try {
            $service = $this->aadServiceResolver->resolve($req->input('connectorName'));
            $this->response = $service->getUnmatchableDrilldownAssets($req);
            return $this->sendResponse(
                message: __('message.fetched_successfully', ['name' => 'AAD Unmatchable Assets']),
                status_code : Response::HTTP_OK,
                data : $this->response,
                executionTime : $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getAidentifyFilters(Request $req) {
        try {
            $service = $this->aadServiceResolver->resolve($req->input('connectorName'));
            $this->response = $service->getAidentifyFilters($req);
            return $this->sendResponse(
                message: __('message.fetched_successfully', ['name' => 'AAD Filters']),
                status_code : Response::HTTP_OK,
                data : $this->response,
                executionTime : $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
}
