<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Models\Company\Company;
use App\Models\OCS\TagClientLink;
use App\Models\SuggestedMatchesMetaData;
use App\Services\v8\OCSAgentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class OCSAgentController extends Controller
{
    /**
     * @var mixed
     */
    protected $response = [];

    /**
     * @var object
     */
    public $action;

    /**
     * @var int $status
     */
    protected $status = Response::HTTP_OK; // 200

    /**
     * @var string $message
     */
    protected $message = '';

    /**
     * @var object
     */
    protected $startExecutionTime;

    public function __construct()
    {
        $this->action = new OCSAgentService();
        $this->startExecutionTime = microtime(true);
    }
    /**
     * Create agent executable file with custom tag
     */
    public function generateExecutable(Request $request)
    {
        try {
            $this->response =  $this->action->getAction($request, 'generateExecutable');
            if (empty($this->response)) {
                $this->message = 'Download failed. Please try again later.';
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
            } else {
                $this->message = 'Download successfully';
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $request);
        }
    }

    /**
     * fetch assets from aithentic OCS database and aithentic database
     */
    public function fetchAssets(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'fetchAssets');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Assets']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * fetch ocs filters data
     */
    public function ocsFilters(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'ocsFilters');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Filters']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * match ocs assets against created assets to update mac address/host name/serial number
     */
    public function matchAssets(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'matchAssets');
            return $this->sendResponse(
                __('message.assets_matched'),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * get hardware asset details
     */
    public function getHardwareDetails(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'getHardwareDetails');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Assets']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }
    /**
     * get hardware asset details
     */
    public function getSoftwareDetails(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'getSoftwareDetails');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Assets']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * get hardware asset details
     */
    public function getNetworkDetails(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'getNetworkDetails');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Assets']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * get hardware asset details
     */
    public function getDevicesDetails(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'getDevicesDetails');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Assets']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * get hardware asset details
     */
    public function createdAssetProducts(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'createdAssetProducts');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Products']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * get hardware asset details
     */
    public function createdAssetBrands(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'createdAssetBrands');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Brands']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * get hardware asset details
     */
    public function createdAssetDepartments(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'createdAssetDepartments');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Departments']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * get hardware asset details
     */
    public function createdAssetLocations(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'createdAssetLocations');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Locations']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * list network discovered assets with tag name
     */
    public function agentsAndAssets(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'agentsAndAssets');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Assets']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * list network discovered assets with tag name
     */
    public function IPDiscoveredAssets(Request $req, $hardwareId)
    {
        try {
            $this->response =  $this->action->getAction($req, 'IPDiscoveredAssets', $hardwareId);
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Assets']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * This function is used to handle the generation of alerts during the download or installation of the agent.
     * Additionally, it is used for the insertion of Tag names into a TagClientLink table.
     */
    public function generateAlertAndUpdateTag(Request $request)
    {
        try {
            $this->response =  $this->action->getAction($request, 'generateAlertAndUpdateTag');
            return $this->response;
        } catch (\Exception $e) {
            return $this->apiException($e, $request);
        }
    }

    /**
     * This function is used to insert tags retrieved from the agent.
     */
    public function insertTagValue(Request $request)
    {
        try {
            $attempts = 0;
            $maxAttempts = 20;
            $waitMinSeconds = 2;
            $waitMaxSeconds = 10;

            if ($request->Token && $request->Token == config('app.asset_discovery_token')) {
                do {
                    $this->response = $this->action->getAction($request, 'insertTagValue');
                    if ($this->response !== 'error' && $this->response !== 'false') {
                        return $this->response;
                    }
                    $waitTime = random_int($waitMinSeconds, $waitMaxSeconds);
                    sleep($waitTime);
                    $attempts++;
                } while ($attempts < $maxAttempts);
            }
            return "false";
        } catch (\Exception $e) {
            Log::info("Error while saving the tag name from script file -> " . $e->getMessage());
            return "false";
        }
    }

    /**
     * unmatch ocs assets against created assets for automation testing purposes
     */
    public function unMatchAssets(Request $req)
    {
        try {
            $this->response =  $this->action->unMatchAssets($req);
            return $this->sendResponse(
                __('message.assets_unmatched'),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * This function is used to download the files from the S3 bucket
     */
    public function aadDownloadFiles(Request $request)
    {
        try {
            // Checking auth token
            if ($request->token && $request->token ==  config('app.asset_discovery_token')) {
                $fileNameFromRequest = $request->file;
                $tagClientLink = new TagClientLink();
                $downloadableFilesName = $tagClientLink->getDownloadableFiles($request->clientId);
                if (array_key_exists($fileNameFromRequest, $downloadableFilesName)) {
                    if ($fileNameFromRequest == "config") {
                        $configRequest = new Request;
                        $configRequest->replace([
                            'os' => 'windows',
                            'isOnlyForConfig' => 'true',
                            'clientId' => $request->clientId,
                            'isMultiInstaller' => 'true'
                        ]);
                        $this->action->getAction($configRequest, 'generateExecutable');
                    }
                    $url = Storage::disk(S3_PUBLIC_BUCKET)->temporaryUrl($downloadableFilesName[$fileNameFromRequest], now()->addMinutes(S3_EXPORT_FILE_EXP_TIME));
                } else {
                    $url = Storage::disk(S3_PUBLIC_BUCKET)->temporaryUrl("AAD/files/" . $fileNameFromRequest, now()->addMinutes(S3_EXPORT_FILE_EXP_TIME));
                }

                // Fetching the file from the S3 bucket
                $response = Http::get($url);

                if ($response->successful()) {
                    // Extracting the file name from the URL
                    $fileName = basename(parse_url($url, PHP_URL_PATH));

                    // Return file response
                    return response($response->body(), 200, [
                        'Content-Type' => 'application/octet-stream',
                        'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
                    ]);
                }
            }
            return "false";
        } catch (\Exception $e) {
            Log::info("Error while downloading the files from S3 bucket: " . $e->getMessage());
            return "false";
        }
    }

    /**
     * This function is used to validate the tag value.
     */
    public function validateTagValue(Request $request)
    {
        try {
            $result = "false";
            // Check if the token is valid
            if (!$request->Token || $request->Token !== config('app.asset_discovery_token')) {
                return "false";
            }

            // If Tag key is present, it means that request to check the tag value validation
            if (isset($request->Tag) && !empty($request->Tag)) {
                $tagValue = $request->Tag;
                // Check if the tag format is valid
                if (strpos($tagValue, '-') !== false) {
                    [$companyNameFromTag, $clientIdFromTag] = explode("-", $tagValue, 2);

                    $companyName = Company::where('ClientId', $clientIdFromTag)->value('CompanyName') ?? '';
                    $companyName   = str_replace(' ', '_', strtolower($companyName));

                    $isCompanyNameMatch = $companyName === $companyNameFromTag;
                    $isTagExists = TagClientLink::where(['TAG' => $tagValue, 'STATUS' => 'Active'])->exists();
                    if ($isCompanyNameMatch && $isTagExists) {
                        $result = $tagValue;
                    }
                }
            }
            return $result;
        } catch (\Exception $e) {
            Log::info("Error occurred during tag value validation: " . $e->getMessage());
            return "false";
        }
    }

    /**
     * get cve data reporting details
     */
    public function fetchCVEDataReporting(Request $req)
    {
        try {
            $this->response = null;
            if ($req->Type == 'ByComputer') {
                $this->response =  $this->action->getAction($req, 'fetchCVEDataReportingByComputer');
            } else {
                $this->response =  $this->action->getAction($req, 'fetchCVEDataReportingBySoftware');
            }
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'CVE Data']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * get cve reprting data for one software
     */
    public function fetchSoftwareCVEDataReporting(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'fetchSoftwareCVEDataReporting');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'CVE Data']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * fetch auto created assets
     */
    public function getAutoCreatedAssets(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'getAutoCreatedAssets');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Assets']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * Fetches details of discovered assets, including IP addresses discovered and SNMP.
     */
    public function fetchDiscoveredAssetsListing(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'fetchDiscoveredAssetsListing');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Discovered assets listing']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * Fetches details of particular discovered asset.
     */
    public function getDiscoveredAssetDetails(Request $req)
    {
        try {
            $this->response =  $this->action->getAction($req, 'getDiscoveredAssetDetails');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => DISCOVERED_ASSET_DETAIL]),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * This function is used to fetch the sub-listing of assets based on the brand and description
     */
    public function fetchAssetsSubData(Request $req) {
        try {
            $this->response =  $this->action->getAction($req, 'fetchAssetsSubData');
            return $this->sendResponse(
                __('message.fetched_successfully', ['name' => DISCOVERED_ASSET_DETAIL]),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     * Create matched assets from different data sources.
     */
    public function createMatchedAssets(Request $req) {
        try {
            $this->response =  $this->action->getAction($req, 'createMatchedAssets');
            return $this->sendResponse(
                __('message.assets_matched'),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    /**
     *
     */
    public function fetchAutoMatchedData(Request $req) {
        try {
            $this->response =  $this->action->getAction($req, 'fetchAutoMatchedData');
            return $this->sendResponse(
                $this->response['message'],
                $this->response['status'],
                $this->response['data'],
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    public function unlinkMatchedAssets(Request $req){
        try {
            $this->response =  $this->action->getAction($req, 'unlinkMatchedAssets');
            return $this->sendResponse(
                __('message.assets_unmatched'),
                $this->status,
                '',
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }

    public function suggestedMatchesMetaStatus(Request $req) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId ?? '';
            return SuggestedMatchesMetaData::where('ClientId', $clientId)
                ->select(
                    DB::raw("CASE
                                WHEN LastRunAt IS NULL THEN NULL
                                ELSE LastRunAt
                    END AS LatestCompletedAt"),
                    DB::raw("CASE
                                WHEN ManuallyLastRunAt IS NULL
                                    OR TIMESTAMPDIFF(HOUR, ManuallyLastRunAt, UTC_TIMESTAMP()) > 24
                                THEN true
                                ELSE false
                    END AS RerunStatus")
                )
                ->get();
        } catch (\Exception $e) {
            return $this->apiException($e, $req);
        }
    }
}
