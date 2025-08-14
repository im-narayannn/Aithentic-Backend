<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use App\Models\Company\Company;
use App\Models\OCS\TagClientLink;
use App\Services\v1\OCSAgentService;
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
                __('message.updated_successfully', ['name' => 'Matched Assets']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
                __('message.updated_successfully', ['name' => 'Matched Assets']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            $this->apiException($e);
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
                    $url = Storage::disk(S3_PUBLIC_BUCKET)->url($downloadableFilesName[$fileNameFromRequest]);
                } else {
                    $url = Storage::disk(S3_PUBLIC_BUCKET)->url("AAD/files/" . $fileNameFromRequest);
                }

                // Fetching the file from the S3 bucket
                $response = Http::get($url);

                if ($response->successful()) {
                    // Extracting the file name from the URL
                    $fileName = pathinfo($url, PATHINFO_BASENAME);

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
            $this->apiException($e);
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
            $this->apiException($e);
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
            $this->apiException($e);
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
            \Log::error($e->getMessage());
            $this->apiException($e);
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
                __('message.fetched_successfully', ['name' => 'Discovered asset detail']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            \Log::error($e->getMessage());
            $this->apiException($e);
        }
    }
}
