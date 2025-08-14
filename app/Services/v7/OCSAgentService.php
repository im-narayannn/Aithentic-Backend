<?php

namespace App\Services\v7;

use App\Jobs\v7\InsertMultiMacAddressJob;
use App\Jobs\v7\SystemAlertV7 as SystemAlert;
use App\Models\Alerts\Alert;
use App\Models\MatchedAssetsModel;
use App\Models\OCS\Account;
use App\Models\OCS\InventoriedItemTech;
use App\Models\OCS\TagClientLink;
use App\Models\Technology\BrandProductMaster;
use App\Models\Technology\ItemTech;
use App\Models\Technology\ItemTechAttributes;
use App\Models\Technology\ItemTechLog;
use App\Models\Technology\TechAttributes;
use App\Models\Technology\TechGroupTechTypeLink;
use App\Models\Technology\TechGroupTypeTechAttrbuteLink;
use App\Models\Technology\TechTypeTechAttributeLink;
use App\Models\User\UserClientLink;
use App\Models\User\User;
use App\Services\Traits\v7\AADTrait;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

use Exception;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use ZipArchive;

/** php:S112 is Used to ignore the throw Generic exception sonar error
* @SuppressWarnings("php:S112")
*/
class OCSAgentService {
    use AADTrait;

    protected $response = [];
    protected $ocsDbName;
    protected $apiDbName;
    protected $ocsInternalDbName;

    protected $productVersionId = 15;
    protected $perPage = 50;

    protected $macAddress   = MAC_ADDRESS;
    protected $hostName     = TechAttributes::COMPUTER_HOSTNAME;
    protected $serialNumber = TechAttributes::SERIAL_NO;

    protected $fileName = 'OCSAgentService';
    protected const ITEMTECH_ALAIS = '.ItemTech as it';
    protected $clientId;

    public function __construct() {
        $this->ocsDbName = config('database.connections.mysql_ocs.database');
        $this->ocsInternalDbName = config('database.connections.mysql_internal_ocs.database');
        $this->apiDbName = config('database.connections.mysql.database');
        $this->clientId = (auth('api')->user()) ? auth('api')->user()->userClientLink->ClientId : '';
    }

    public function getAction($request, $action, $id = null) { //NOSONAR
        switch ($action) {
            case "generateExecutable":
                $this->response = $this->generateExecutable($request);
                break;
            case "fetchAssets":
                $this->response = $this->fetchAssets($request);
                break;
            case "ocsFilters":
                $this->response = $this->ocsFilters($request);
                break;
            case "matchAssets":
                $this->response = $this->matchAssets($request);
                break;
            case "getHardwareDetails":
                $this->response = $this->getHardwareDetails($request);
                break;
            case "getSoftwareDetails":
                $this->response = $this->getSoftwareDetails($request);
                break;
            case "getNetworkDetails":
                $this->response = $this->getNetworkDetails($request);
                break;
            case "getDevicesDetails":
                $this->response = $this->getDevicesDetails($request);
                break;
            case "createdAssetProducts":
                $this->response = $this->createdAssetProducts($request);
                break;
            case "createdAssetBrands":
                $this->response = $this->createdAssetBrands($request);
                break;
            case "createdAssetDepartments":
                $this->response = $this->createdAssetDepartments($request);
                break;
            case "createdAssetLocations":
                $this->response = $this->createdAssetLocations($request);
                break;
            case "agentsAndAssets":
                $this->response = $this->agentsAndAssets($request);
                break;
            case "IPDiscoveredAssets":
                $this->response = $this->ipDiscoveredAssets($request, $id);
                break;
            case "generateAlertAndUpdateTag":
                $this->response = $this->generateAlertAndUpdateTag($request);
                break;
            case "insertTagValue":
                $this->response = $this->insertTagValue($request);
                break;
            case "fetchCVEDataReportingByComputer":
                $this->response = $this->fetchCVEDataReportingByComputer($request);
                break;
            case "fetchCVEDataReportingBySoftware":
                $this->response = $this->fetchCVEDataReportingBySoftware($request);
                break;
            case "fetchSoftwareCVEDataReporting":
                $this->response = $this->fetchSoftwareCVEDataReporting($request);
                break;
            case "getAutoCreatedAssets":
                $this->response = $this->getAutoCreatedAssets($request);
                break;
            case "fetchDiscoveredAssetsListing":
                $this->response = $this->fetchDiscoveredAssetsListing($request);
                break;
            case "getDiscoveredAssetDetails":
                $this->response = $this->getDiscoveredAssetDetails($request);
                break;
            case "fetchAssetsSubData":
                $this->response = $this->fetchAssetsSubData($request);
                break;
            case "fetchAutoMatchedData":
                $this->response = $this->fetchAutoMatchedData($request);
                break;
            case "createMatchedAssets":
                $this->response = $this->createMatchedAssets($request);
                break;
            default:
                $this->response = null;
        }
        return $this->response;
    }

    /**
     * Generate ocs agent executable file
     *
     */
    private function generateExecutable($request) //NOSONAR
    {
        try {
            $osType = $request->os;
            $parentFolder = 'Aithentic-Agent/';

            // Logged in user details
            if (!$request->has('isMultiInstaller')) {
                $user       = auth('api')->user();
                $userId = $user->UserId;
                $companyName = $user->userClientLink->userCompany->CompanyName;
                $companyName   = str_replace(' ', '_', strtolower($companyName));
                $clientId   = $user->userClientLink->ClientId;
            } else {
                $clientId = $request->clientId;
                $userId = UserClientLink::where('ClientId', $clientId)->value('UserId');
                $companyName = '';
            }

            // OCS server url
            $ocsServerUrl = config('app.ocs_server_url');

            // Get download count of particular client
            $getClientCount = TagClientLink::where('CLIENTID', $clientId)->get()->count();
            $getClientCount += 1;

            // AWS S3 Directory Path
            $s3 = Storage::disk(S3_PRIVATE_BUCKET);
            $newDirectoryName = $companyName . '-' . $clientId . '-' . $getClientCount;
            $newDirectoryPath = $parentFolder . 'Junk-Files/' . $newDirectoryName . '/';

            // Local Directory Path
            $localFilePath = public_path($parentFolder) . $newDirectoryName . '.sh';
            $zipFolderName = 'Aithentic-Agent.zip';

            // Add custom tag
            $tagPlaceholder    = "{{tag}}";
            $urlPlaceholder    = "{{url}}";
            $tokenPlaceHolder  = "{{token}}";
            $clientIdPlaceHolder  = "{{clientId}}";
            $apiUrlPlaceHolder = "{{apiUrl}}";
            $userIdPlaceHolder = "{{userId}}";
            $envNamePlaceholder = "{{envName}}";

            $tagValue    = $newDirectoryName;
            $tokenValue  = config('app.asset_discovery_token');
            $apiUrl      = config('app.app_api_url');
            $envName     = config('app.channel_url') . '-';
            if ($envName == 'preproduction-') {
                $envName = 'pre-prod-';
            } elseif ($envName == 'production-') {
                $envName = '';
            }

            // Default Value
            $response = false;
            $defaultFolder = 'Defaults-Files/';
            $timestamp = Carbon::now()->timestamp;

            $envIndex = config('app.env_index');

            // Checking OS type
            switch ($osType) {
                case LINUX_OS:
                    // Get a pre-scripted template file from AWS s3
                    $shFileTemplatePath = $s3->temporaryUrl(
                        $parentFolder . $defaultFolder . 'aithentic-agent-linux-installer.sh',
                        now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
                    );

                    $linuxDocument = $s3->temporaryUrl(
                        $parentFolder . $defaultFolder . 'linux_instructions.txt',
                        now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
                    );

                    $fileContents = file_get_contents($linuxDocument);
                    $linuxDocLocalPath = public_path($parentFolder) . $newDirectoryName . $timestamp . '.txt';
                    file_put_contents($linuxDocLocalPath, $fileContents);

                    // Replace the search string with the replacement string
                    $file_contents = file_get_contents($shFileTemplatePath);
                    $file_contents = str_replace(
                        [
                            $tagPlaceholder,
                            $urlPlaceholder,
                            $tokenPlaceHolder,
                            $clientIdPlaceHolder,
                            $apiUrlPlaceHolder,
                            $userIdPlaceHolder,
                            $envNamePlaceholder
                        ],
                        [
                            $tagValue,
                            $ocsServerUrl,
                            $tokenValue,
                            $clientId,
                            $apiUrl,
                            $userId,
                            $envName
                        ],
                        $file_contents
                    );

                    // Save file in local directory
                    file_put_contents($localFilePath, $file_contents);

                    // Create a new zip instance
                    $zip = new ZipArchive;
                    // Store newly created zip file in local storage
                    $zipFileLocalPath = public_path($parentFolder . $zipFolderName);
                    if ($zip->open($zipFileLocalPath, ZipArchive::CREATE) === true) {
                        $zip->addFile($localFilePath, 'aithentic-agent-linux-installer.sh');
                        $zip->addFile($linuxDocLocalPath, 'Aithentic Linux Instructions.txt');
                        $zip->close();
                        $response = $s3->put(
                            $newDirectoryPath . $zipFolderName,
                            file_get_contents($zipFileLocalPath),
                            'private'
                        );
                        // Delete junks files from local storage
                        unlink($zipFileLocalPath);
                        unlink($localFilePath);
                        unlink($linuxDocLocalPath);
                    }
                    break;
                case WINDOWS_OS:
                    // Generate config file and saved in the local storage
                    $getConfigFile = generateConfigFileV7(
                        $parentFolder,
                        $defaultFolder,
                        $tagPlaceholder,
                        $clientId,
                        $userId,
                        $envIndex
                    );

                    $readmeFile = $s3->temporaryUrl(
                        $parentFolder . $defaultFolder . 'README.md',
                        now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
                    );

                    $readmeFileContent = file_get_contents($readmeFile);
                    $readmeFileLocalPath = public_path($parentFolder) . $newDirectoryName . $timestamp . '.md';
                    file_put_contents($readmeFileLocalPath, $readmeFileContent);

                    // Check if the request is only for the config file
                    if (!$request->has('isOnlyForConfig')) {
                        // Check if the request is for a multi-installation script or not
                        $isRequestForMultiInstaller = ($request->has('isSingle') && $request->isSingle == "false");

                        // Determine file extensions and paths
                        $localFileExtension = $isRequestForMultiInstaller ? '.ps1' : '.exe';
                        $executableFileLocalPath = $parentFolder . $timestamp . $localFileExtension;
                        $awsFileExtension = $isRequestForMultiInstaller
                            ? 'aithentic-agent-windows-script.ps1'
                            : 'aithentic-agent.exe';
                        $executableFileAwsPath = $s3->temporaryUrl(
                            $parentFolder . $defaultFolder . $awsFileExtension,
                            now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
                        );

                        // Download and save the executable file locally
                        $fileContents = file_get_contents($executableFileAwsPath);
                        if ($isRequestForMultiInstaller) {
                            // Define the placeholder values and their corresponding replacements
                            $replacements = [
                                $envNamePlaceholder => $envName,
                                $tokenPlaceHolder => $tokenValue,
                                $clientIdPlaceHolder => $clientId
                            ];
                            $fileContents = strtr($fileContents, $replacements);
                        }
                        file_put_contents($executableFileLocalPath, $fileContents);

                        // Create a ZIP archive
                        $zip = new ZipArchive;
                        $zipFileLocalPath = public_path($parentFolder . $newDirectoryName . '.zip');
                        if ($zip->open($zipFileLocalPath, ZipArchive::CREATE) === true) {
                            $zip->addFile($executableFileLocalPath, $awsFileExtension);
                            $zip->addFile($readmeFileLocalPath, 'README.md');
                            if (!$isRequestForMultiInstaller) {
                                $zip->addFile($getConfigFile->localPath, 'aithentic.cfg');
                            }
                            $zip->close();

                            // Upload the ZIP file to AWS S3
                            $response = $s3->put(
                                $newDirectoryPath . $zipFolderName,
                                file_get_contents($zipFileLocalPath),
                                'private'
                            );

                            // Delete temporary files from local storage
                            unlink($zipFileLocalPath);
                            unlink($executableFileLocalPath);
                            unlink($readmeFileLocalPath);
                        }
                    }
                    // Upload the config file to the public bucket.
                    uploadToPublicS3Bucket($clientId, $getConfigFile->localPath);
                    unlink($getConfigFile->localPath);
                    break;
                case MAC_OS:
                    if ($request->has('isSingle') && $request->isSingle == "false") {
                        $getDataFromS3 = $s3->temporaryUrl(
                            $parentFolder . $defaultFolder . 'installer.sh',
                            now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
                        );
                        $fileContents = file_get_contents($getDataFromS3);

                        $localFilePath = sprintf(
                            '%s%s-%s.sh',
                            $parentFolder,
                            $clientId,
                            $timestamp
                        );
                        file_put_contents(public_path($localFilePath), $fileContents);

                        // Create a new zip instance
                        $zip = new ZipArchive;

                        // Store newly created zip file in local storage
                        $zipFileLocalPath = public_path("{$parentFolder}{$timestamp}-{$zipFolderName}");
                        if ($zip->open($zipFileLocalPath, ZipArchive::CREATE) === true) {
                            $zip->addFile($localFilePath, 'installer.sh');
                            $zip->close();
                            $response = $s3->put(
                                $newDirectoryPath . $zipFolderName,
                                file_get_contents($zipFileLocalPath),
                                'private'
                            );
                            // Delete junks files from local storage
                            unlink($zipFileLocalPath);
                            unlink($localFilePath);
                        }
                        break;
                    }

                    // Generate config file and saved in the local storage
                    $getConfigFile = generateConfigFileV7(
                        $parentFolder,
                        $defaultFolder,
                        $tagPlaceholder,
                        $clientId,
                        $userId,
                        $envIndex
                    );
                    $publicBucket = Storage::disk(S3_PUBLIC_BUCKET);
                    $localScriptFilePath = $parentFolder . Carbon::now()->timestamp . '.sh';
                    $macOsScriptFile = $publicBucket->temporaryUrl('OCS/mac_os.sh', now()->addMinutes(S3_EXPORT_FILE_EXP_TIME));
                    $macOsScriptFileContent = file_get_contents($macOsScriptFile);
                    $macOsScriptFileContent = str_replace(
                        [
                            $tagPlaceholder,
                            $urlPlaceholder,
                            $tokenPlaceHolder,
                            $clientIdPlaceHolder,
                            $apiUrlPlaceHolder,
                            $userIdPlaceHolder
                        ],
                        [
                            $tagValue,
                            $ocsServerUrl,
                            $tokenValue,
                            $clientId,
                            $apiUrl,
                            $userId
                        ],
                        $macOsScriptFileContent
                    );
                    file_put_contents($localScriptFilePath, $macOsScriptFileContent);

                    $localZipFilePath = $parentFolder . Carbon::now()->timestamp . 'zip';
                    $macOsZipFile = $publicBucket->temporaryUrl('OCS/Aithentic Agent.zip', now()->addMinutes(S3_EXPORT_FILE_EXP_TIME));
                    $fileContents = file_get_contents($macOsZipFile);
                    file_put_contents($localZipFilePath, $fileContents);

                    $zip = new ZipArchive;
                    if ($zip->open($localZipFilePath) === true) {
                        $zip->addFile($getConfigFile->localPath, 'aithentic.cfg');
                        $zip->close();
                        $response = $s3->put(
                            $newDirectoryPath . $zipFolderName,
                            file_get_contents($localZipFilePath),
                            'private'
                        );
                        // Delete junks files from local storage
                        unlink(public_path($localZipFilePath));
                        unlink(public_path($localScriptFilePath));
                    }
                    // Upload the config file to the public bucket.
                    uploadToPublicS3Bucket($clientId, $getConfigFile->localPath);
                    unlink($getConfigFile->localPath);
                    break;
                default:
                    break;
            }
            if ($response) {
                // Generate an alert for agent download for all users associated with the current clients.
                self::generateAlertAndUpdateTag($user->userClientLink, ucfirst($osType));
                return $s3->temporaryUrl(
                    $newDirectoryPath . $zipFolderName,
                    now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
                );
            }
            return false;
        } catch (Exception $e) {
            throw new Exception($e->getMessage()."****generateExecutable::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * fetch assets from aithentic OCS database and aithentic database
     */
    private function fetchAssets($req) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;

            $pageType  = $req->Page ?? ''; // Page type "next" or "prev"
            $perPage   = $req->PerPage ?? 100; // Per page length

            // Initialize the response array
            $response = [];

            if (is_null($req->Type) || $req->Type === "OCS") {
                $offset = (($req->OCSPage ?? 1) - 1) * $perPage;
                $ocsAssets = $this->getAADAssetsGrouped($clientId, $perPage, $offset, $req);
                $response['OCSAssets'] = $ocsAssets['data']; // Exclude the last record
                $response['OCSHasMore'] = $ocsAssets['hasMore'];
            }

            if (is_null($req->Type) || $req->Type === "System") {
                $systemAssets = $this->getSystemAssetsGrouped(
                    $clientId,
                    $pageType,
                    $perPage,
                    $req
                );
                $response['SystemAssets'] = $systemAssets->slice(0, $perPage); // Exclude the last record
                $response['SystemHasMore'] = $systemAssets->count() > $perPage;
            }
            return $response;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****fetchAssets::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * fetch all brands of OCS
     */
    private function ocsFilters() {
        try {
            $user = auth('api')->user();
            $clientId = $user->userClientLink->ClientId;
            $invalidIpMask = config('app.invalid_ip_mask');
            $ocsAssets = $this->ocsFilterData($clientId);

            $brands = $ocsAssets->pluck('Brand')
            ->unique()
                ->sortBy('Brand')
                ->values();

            $tags = $ocsAssets->pluck('Tag')
            ->unique()
                ->sortBy('Tag')
                ->values();

            $macAddr = $ocsAssets->pluck('MacAddress')
            ->filter()
            ->unique(function ($item) {
                return strtolower($item);
            })
                ->sortBy('MacAddress')
                ->values();

            $subnet = $ocsAssets->pluck('Subnet')
            ->filter(function ($value) use ($invalidIpMask) {
                return !empty($value) && $value !== $invalidIpMask;
            })
                ->unique()
                ->sortBy('Subnet')
                ->values();

            $ipAddress = $ocsAssets->pluck('IPAddress')
            ->unique()
                ->sortBy('IPAddress')
                ->values();

            return [
                'Brands' => $brands,
                'Tags' => $tags,
                'MacAddress' => $macAddr,
                'subnet' => $subnet,
                'ipAddress' => $ipAddress,
            ];
        } catch (\Exception $e) {
            throw new Exception(
                $e->getMessage() . "****ocsFilters::{$this->fileName}"
            );
        }
    }

    /**
     * match OCS discovered asset with created asset
     * @SuppressWarnings("php:S134")
     */
    private function matchAssets($req) { //NOSONAR
        try {
            $userDetails = auth('api')->user();
            $userClientLink = $userDetails->userClientLink;
            $userId = $userDetails->UserId;
            $clientId = $userClientLink->ClientId;
            $results = [];
            $itemTechIds = [];
            $entityIds = [];

            if (isset($req->UI)) {
                $req->merge(['UserId' => $userId]);
            } else {
                $req->merge(['UserId' => $userId, 'ClientId' => $clientId]);
            }

            if (isset($req->ItemTechData[0]['System_MacAddress']) && $req->ItemTechData[0]['System_MacAddress']) {
                return self::matchAssetsBulk($req, $clientId, $userId);
            }

            $dataSourceDetails = DB::table("DataSource")
                ->select("DataSourceId", "SourceName")
                ->get();

            foreach ($req->ItemTechData as $val) {
                $itemTechIds[] = $val['ItemTechId'];
                $entityIds[] = $val['EntityId'];
            }

            $itemTechCollection = $this->getParticularSystemAssetDetails($itemTechIds);
            $existingMatchedAssets = $this->getExistingMatchedAssets($entityIds, $itemTechIds, $req->ClientId);

            foreach ($req->ItemTechData as $val) {
                DB::beginTransaction();
                $val = (object)$val;

                $sourceName = "OCS_" . $val->EType;
                $dataSource = $dataSourceDetails->firstWhere("SourceName", $sourceName);
                if (!$dataSource) {
                    $results[] = [
                        "status" => "fail",
                        "message" => "Data Source not found."
                    ];
                    continue;
                }
                $dataSourceId = $dataSource->DataSourceId;

                $isAssetAlreadyMatched = $existingMatchedAssets->where('EntityId', $val->EntityId)
                    ->where('ItemTechId', $val->ItemTechId)
                    ->where('DataSourceId', $dataSourceId)
                    ->count() > 0;

                if ($isAssetAlreadyMatched) {
                    $results[] = [
                        "status" => "fail",
                        "message" => "Asset already matched."
                    ];
                    continue;
                }

                if ($val->EType == "AgentInstalled") {
                    $ocsAsset = $this->getParticularOCSAssetDetails($val, $req->ClientId, $req->UserId);
                } else {
                    $ocsAsset = $this->getParticularIPAssetDetails($val);
                }

                if (!count($ocsAsset)) {
                    $results[] = [
                        "status" => "fail",
                        "message" => "AAD Asset data missing."
                    ];
                    Log::channel('app_logs')->error(json_encode($val));
                    continue;
                }

                $systemAsset = $itemTechCollection->where('ItemTechId', $val->ItemTechId)->first();
                if (!($systemAsset)) {
                    $results[] = [
                        "status" => "fail",
                        "message" => "Aithentic Asset data missing."
                    ];
                    Log::channel('app_logs')->error(json_encode($val));
                    continue;
                }
                
                if (isset($ocsAsset[0])) {
                    $ocsAsset = $ocsAsset[0];
                } else {
                    $results[] = [
                        "status" => "fail",
                        "message" => "Asset data missing."
                    ];
                    continue;
                }
                $logTableData = [
                    'ClientId' => $req->ClientId,
                    'OCS_TAG' => $ocsAsset->Tag,
                    'OCS_HARDWARE_ID' => $ocsAsset->HardwareId,
                    'OCS_MacAddress' => $ocsAsset->{$this->macAddress},
                    'OCS_IPAddress' => $ocsAsset->IPAddress,
                    'OCS_SerialNumber' => $ocsAsset->{$this->serialNumber},
                    'OCS_HostName' => $ocsAsset->{$this->hostName},
                    'OCS_Type' => $ocsAsset->EType,
                    'OCS_EI' => $ocsAsset->EntityId,
                    'System_ItemTechId' => $systemAsset->ItemTechId,
                    'System_MacAddress' => $systemAsset->{$this->macAddress},
                    'System_SerialNumber' => $systemAsset->{$this->serialNumber},
                    'System_HostName' => $systemAsset->{$this->hostName},
                    'CreatedBy' => $req->UserId
                ];

                $isLogCreated = DB::table("AADMatchedAssetsLogs")->insert($logTableData);

                if (!$isLogCreated) {
                    Log::info("Not able to save data into log table.");
                    Log::info($val);
                    continue;
                }

                $product = BrandProductMaster::find($systemAsset->BrandProductId);

                $techGroupTypeLink = TechGroupTechTypeLink::where([
                    'TechGroupId' => $product->TechGroupId,
                    'TechTypesId' => $product->TechTypesId
                ])->first();

                if ($techGroupTypeLink) {
                    $techGroupTypeLinkId = $techGroupTypeLink->TechGroup_TechType_LinkId;

                    $attributesExistsForSelectedProduct = TechGroupTypeTechAttrbuteLink::where(
                        'TechGroupTypeId',
                        $techGroupTypeLinkId
                    )->pluck('TechAttributeId')->toArray();
                    $attributeExistsForSelectedType = TechTypeTechAttributeLink::where(
                        'TechTypesId',
                        $product->TechTypesId
                    )->pluck('TechAttributeId')->toArray();
                    // if not then send alert to admin
                    $template = DB::table('AlertTemplate')
                        ->where('AlertSourceTypeId', Alert::MAC_ATTRIBUTE_ADDED)
                        ->first();
                    $attributes = TechAttributes::where('AttributeName', MAC_ADDRESS)
                        ->orWhere('AttributeName', TechAttributes::COMPUTER_HOSTNAME)
                        ->orWhere('AttributeName', TechAttributes::SERIAL_NO)
                        ->where("TechAttributesStatus", ACTIVE)
                        ->pluck('AttributeName', 'TechAttributesId')->toArray();
                    $createdAttributes = ItemTechAttributes::where('ItemTechId', $val->ItemTechId)
                        ->pluck('AttributeId')->toArray();
                    foreach ($attributes as $attributeId => $attributeName) {
                        if (
                            $ocsAsset->{$attributeName}
                            && !(in_array($attributeId, $attributeExistsForSelectedType)
                                || in_array($attributeId, $attributesExistsForSelectedProduct)
                            )
                        ) {
                            if (!in_array($attributeId, $createdAttributes)) {
                                Alert::insert([
                                    'ClientId' => ADMIN_CLIENT_ID,
                                    'UserId' => ADMIN_CLIENT_ID,
                                    'EntityId' => 0,
                                    'Content' => str_replace(
                                        ['<Attribute>', '<TechGroup>', '<TechType>', '<ClientName>'],
                                        [
                                            $ocsAsset->{$attributeName} . ' ' . $attributeName,
                                            DB::table('TechGroup')
                                                ->where('TechGroupId', $product->TechGroupId)
                                                ->first()->GroupName,
                                            DB::table('TechTypes')
                                                ->where('TechTypesId', $product->TechTypesId)
                                                ->first()->TechType,
                                            DB::table('Company')
                                                ->where('CompanyId', $userClientLink->CompanyId)
                                                ->first()->CompanyName
                                        ],
                                        $template->TemplateDesc
                                    ),
                                    'AlertSourceTypeId' => Alert::MAC_ATTRIBUTE_ADDED
                                ]);
                                $this->createOrUpdateAttributes($systemAsset, $ocsAsset, $attributeId, $attributeName);
                            } else {
                                $this->createOrUpdateAttributes($systemAsset, $ocsAsset, $attributeId, $attributeName);
                            }
                        } else {
                            if ($ocsAsset->{$attributeName}) {
                                $this->createOrUpdateAttributes($systemAsset, $ocsAsset, $attributeId, $attributeName);
                            }
                        }
                    }

                    ItemTech::where(['ItemTechId' => $systemAsset->ItemTechId])
                        ->update(['UpdatedBy' => $userId]);


                    Technology::insertInLog(
                        $val->ItemTechId,
                        'Asset Matched',
                        $systemAsset->LifeCycleStatusId,
                        __('message.matched_discovered_asset_to_existing_asset'),
                        $systemAsset->UpdatedBy,
                        Carbon::now()->toDateTimeString(),
                        '',
                        '',
                        null,
                        null,
                        1
                    );
                }

                $matchedAssets['ClientId'] = $req->ClientId;
                $matchedAssets['ItemTechId'] = $systemAsset->ItemTechId;
                $matchedAssets['EntityId'] = $val->EntityId;
                $matchedAssets['DataSourceId'] = $dataSourceId;
                $matchedAssets['MatchType'] = 'Matched';
                $matchedAssets['MatchedAssetsStatus'] = ACTIVE;
                $matchedAssets['CreatedBy'] = $userId;
                $matchedAssets['UpdatedBy'] = $userId;

                MatchedAssetsModel::updateOrCreate(
                    [
                        'EntityId' => $val->EntityId,
                        'ItemTechId' => $systemAsset->ItemTechId,
                        'DataSourceId' => $dataSourceId
                    ],
                    $matchedAssets
                );
                $results[] = [
                    "status" => "success",
                    "message" => "Asset (AssetId: {$systemAsset->ItemTechId}) matched successfully."
                ];

                /**
                 * If OCS type is AgentInstalled,
                 * then fetch all the mac addresses and insert into the MacAddressItemTechLink table.
                 */
                insertMultipleMacAddress(
                    $req->ClientId,
                    $userId,
                    $systemAsset->ItemTechId,
                    $ocsAsset->HardwareId,
                    OCS_AGENT_SOURCE_ID
                );
                DB::commit();
            }
            return $results;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****matchAssets::{$this->fileName}"); //NOSONAR
        }
    }
    /**
     * function to create or update Attributes and insert in log table for history of changes
     */
    private function createOrUpdateAttributes($item, $val, $attributeId, $attributeName) {
        $attribute = ItemTechAttributes::where([
            'ItemTechId' => $item->ItemTechId,
            'AttributeId' => $attributeId
        ]);
        // containing the current value of the attribute
        $currentValue = $attribute->first();
        if (!$currentValue) {
            $itemAsset = ItemTechAttributes::create([
                'ItemTechId' => $item->ItemTechId,
                'AttributeId' => $attributeId,
                'TechAttributeValue' => $val->{$attributeName}
            ]);
            if ($itemAsset) {
                Technology::insertInLog(
                    $item->ItemTechId,
                    $attributeName == HOST_NAME ? $this->hostName : $attributeName,
                    $item->LifeCycleStatusId,
                    $item->Comment,
                    $item->UpdatedBy,
                    $item->UpdatedAt,
                    '',
                    $val->{$attributeName},
                    null,
                    null,
                    1
                );
            }
        } else {
            $itemUpdate = $attribute->update([
                'TechAttributeValue' => $val->{$attributeName}
            ]);
            // checking if value updated or not and the new value is different from the old value
            if ($itemUpdate && $currentValue != $val->{$attributeName}) {
                Technology::insertInLog(
                    $item->ItemTechId,
                    $attributeName == HOST_NAME ? $this->hostName : $attributeName,
                    $item->LifeCycleStatusId,
                    $item->Comment,
                    $item->UpdatedBy,
                    $item->UpdatedAt,
                    $currentValue->TechAttributeValue ?? '',
                    $val->{$attributeName},
                    null,
                    null,
                    1
                );
            }
        }
    }

    /**
     * fetch agent installed asset data
     */
    private function getHardwareDetails($req) {
        try {
            $tables = [
                'bios' => [
                    'table' => 'bios',
                    'defaultColumn' => 'SSN',
                ],
                'cpus' => [
                    'table' => 'cpus',
                    'defaultColumn' => 'MANUFACTURER'
                ],
                'memories' => [
                    'table' => 'memories',
                    'defaultColumn' => 'CAPTION'
                ],
                'storages' => [
                    'table' => 'storages',
                    'defaultColumn' => 'NAME'
                ],
                'drives' => [
                    'table' => 'drives',
                    'defaultColumn' => 'LETTER'
                ],
                'videos' => [
                    'table' => 'videos',
                    'defaultColumn' => 'NAME'
                ],
                'sounds' => [
                    'table' => 'sounds',
                    'defaultColumn' => 'NAME'
                ],
                'controllers' => [
                    'table' => 'controllers',
                    'defaultColumn' => 'MANUFACTURER'
                ],
                'slots' => [
                    'table' => 'slots',
                    'defaultColumn' => 'NAME'
                ],
                'ports' => [
                    'table' => 'ports',
                    'defaultColumn' => 'TYPE'
                ],
            ];

            $results = [];
            foreach ($tables as $table => $tabledetails) {
                $tableName = $tabledetails['table'];
                $sort = getSorting($req->$tableName, $tabledetails['defaultColumn'], 'asc');
                $results[$tableName] = DB::table($this->ocsDbName . '.' . $table)
                    ->where('HARDWARE_ID', $req->HardwareId)
                    ->orderBy($sort["Column"], $sort["Value"])
                    ->get();
            }

            return [
                'bios' => $results['bios'],
                'processor' => $results['cpus'],
                'memory' => $results['memories'],
                'storage' => $results['storages'],
                'disks' => $results['drives'],
                'videos' => $results['videos'],
                'sounds' => $results['sounds'],
                'slots' => $results['slots'],
                'ports' => $results['ports'],
                'controllers' => $results['controllers']
            ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****getHardwareDetails::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * fetch agent installed asset installed software details
     */
    private function getSoftwareDetails($req) {
        try {
            $sort = getSorting($req->Sort, 'sp.PUBLISHER', 'asc');
            $userClientLink = auth('api')->user()->UserClientLink;
            $softwares = DB::table($this->ocsDbName . '.software as s')
                ->leftJoin(
                    "{$this->apiDbName}.MatchedAssets as ma",
                    function ($q) {
                        $q->on('ma.EntityId', 's.ID')
                            ->where('ma.DataSourceId', OCS_SOFTWARE_SOURCE_ID)
                            ->where(MA_STATUS, ACTIVE);
                    }
                )
                ->leftJoin($this->apiDbName . self::ITEMTECH_ALAIS, 'it.ItemTechId', 'ma.ItemTechId')
                ->leftJoin(
                    $this->apiDbName . ITEMTECHHIERARCHY_ALIAS,
                    function ($q) {
                        $q->on('ith.ItemTechChildId', 'it.ItemTechId')
                            ->whereNotNull('ith.ItemTechParentId')
                            ->where('ith.ItemTechHierarchyStatus', ACTIVE);
                    }
                )
                ->leftJoin($this->ocsDbName . '.software_name as sn', 'sn.ID', 's.NAME_ID')
                ->leftJoin($this->ocsDbName . '.software_version as sv', 'sv.ID', 's.VERSION_ID')
                ->leftJoin($this->ocsDbName . '.software_publisher as sp', 'sp.ID', 's.PUBLISHER_ID')
                ->leftJoin(
                    $this->apiDbName . '.' . BRAND_PRODUCT_MASTER_ALIAS,
                    function ($q) {
                        //$q->on('bpm.BrandId', '=', 'br.BrandId')
                        $q->on('bpm.ProductId', '=', 'sn.NAME');
                    }
                )
                ->leftJoin(
                    $this->ocsInternalDbName . CVE_SEARCH_COMPUTER_ALIAS,
                    function ($join) {
                        $join->on('cve.SOFTWARE_NAME', '=', 'sn.NAME')
                            ->on('cve.HARDWARE_ID', '=', 's.HARDWARE_ID')
                            ->on('cve.VERSION', '=', 'sv.VERSION')
                            ->whereRaw(
                                'cve.CVSS = (SELECT DISTINCT MAX(CAST(cve.CVSS AS DECIMAL(10,2)))
                                                    FROM '
                                    . $this->ocsInternalDbName
                                    . '.cve_search_computer WHERE SOFTWARE_NAME =
                                                    cve.SOFTWARE_NAME AND HARDWARE_ID = cve.HARDWARE_ID)'
                            );
                    }
                )
                ->leftJoin(
                    $this->apiDbName . ITEMTECH_ALAIS_ITS,
                    function ($q) use ($userClientLink) {
                        $q->on('its.BrandProductId', 'bpm.BrandProductId')
                            ->where('its.ClientId', $userClientLink->ClientId)
                            ->where('its.ItemTechStatus', '<>', ItemTech::DELETED);
                    }
                )
                ->leftJoin(
                    $this->apiDbName . '.ItemTechAttributes as ita',
                    function ($q) {
                        $q->on('ita.ItemTechId', 'its.ItemTechId')
                            ->whereColumn('sv.VERSION', 'ita.TechAttributeValue')
                            ->where('ita.AttributeId', $this->productVersionId);
                    }
                )
                ->where(fn($q) => $q->where('it.ClientId', $userClientLink->ClientId)
                    ->orWhere('it.ClientId', null))
                ->where(fn($q) => $q->where('it.ClientId', $userClientLink->ClientId)
                    ->orWhere('it.ClientId', null))
                ->where(
                    function ($q) {
                        $q->where(
                            function ($q) {
                                $q->whereNull('its.ItemTechId')
                                    ->whereNull('ita.TechAttributeValue');
                            }
                        )
                            ->orWhere(
                                function ($q) {
                                    $q->whereNotNull('its.ItemTechId')
                                        ->where(function ($q) {
                                            $q->whereNotNull('ita.TechAttributeValue')
                                                ->orWhere('ita.TechAttributeValue', '<>', '');
                                        })
                                        ->whereColumn('ita.TechAttributeValue', 'sv.VERSION');
                                }
                            )
                            ->orWhere(
                                function ($q) {
                                    $q->whereNotNull('its.ItemTechId')
                                        ->whereNotNull('it.ItemTechId');
                                }
                            );
                    }
                )->selectRaw(
                    's.ID,
                                        s.HARDWARE_ID,
                                        s.COMMENTS,
                                        sp.PUBLISHER,
                                        sn.NAME,
                                        sv.VERSION,
                                        cve.CVSS,
                                        cve.CVE,
                                        cve.LINK,
                                        (case when it.ItemTechId is null
                                            then its.ItemTechId
                                            else it.ItemTechId end) as ItemTechId,
                                        (case when it.AssetId is null
                                            then its.AssetId
                                            else it.AssetId end) as AssetId,
                                        max((case when ith.ItemTechParentId = ?
                                            then true else false end)) as IsChild',
                    [$req->ItemTechParentId]
                )
                ->when(
                    isset($req->SearchInput),
                    fn($q) => $q->where(
                        fn($q) =>
                        $q->where('sp.PUBLISHER', 'like', "%{$req->SearchInput}%")
                            ->orWhere('sn.NAME', 'like', "%{$req->SearchInput}%")
                            ->orWhere('it.AssetId', 'like', "%{$req->SearchInput}%")
                            ->orWhere('its.AssetId', 'like', "%{$req->SearchInput}%")
                    )
                )
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11')
                ->where('s.HARDWARE_ID', $req->HardwareId)
                ->orderBy($sort["Column"], $sort["Value"])
                ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);
            return [
                'softwares' => $softwares,
                'webAppInventory' => [],
                'cveInventory' => []
            ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****getSoftwareDetails::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * fetch agent installed asset bios, proces
     */
    private function getDevicesDetails($req) {
        try {
            //Get sorting values
            $sortMonitors = getSorting($req->monitors, 'MANUFACTURER', 'asc');
            $sortInputDevices = getSorting($req->inputDevices, 'TYPE', 'asc');
            $sortPrinters = getSorting($req->printers, 'NAME', 'asc');
            $sortModems = getSorting($req->modems, 'NAME', 'asc');

            $userClientLink = auth('api')->user()->UserClientLink;
            $monitors = DB::table($this->ocsDbName . '.monitors as m')
                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma", "ma.EntityId", "m.ID")
                ->leftJoin($this->apiDbName . self::ITEMTECH_ALAIS, 'it.ItemTechId', 'ma.ItemTechId')
                ->leftJoin($this->apiDbName . ITEMTECHHIERARCHY_ALIAS, function ($q) {
                    $q->on('ith.ItemTechChildId', 'it.ItemTechId')
                        ->whereNotNull('ith.ItemTechParentId');
                })
                ->leftJoin($this->apiDbName . '.' . BRAND_PRODUCT_MASTER_ALIAS, function ($q) {
                    $q->on('bpm.ProductId', '=', 'm.CAPTION');
                })
                ->leftJoin($this->apiDbName . ITEMTECH_ALAIS_ITS, function ($q) use ($userClientLink) {
                    $q->on('its.BrandProductId', 'bpm.BrandProductId')
                        ->where('its.ClientId', $userClientLink->ClientId);
                })
                ->where(
                    fn($q) => $q->where(
                        'it.ClientId',
                        $userClientLink->ClientId
                    )->orWhere('it.ClientId', null)
                )
                ->selectRaw(
                    'm.*,
                    (case when it.ItemTechId is null then its.ItemTechId else it.ItemTechId end) as ItemTechId,
                    (case when it.AssetId is null then its.AssetId else it.AssetId end) as AssetId,
                    max((case when ith.ItemTechParentId = ? then true else false end)) as IsChild',
                    [$req->ItemTechParentId]
                )
                ->where('m.HARDWARE_ID', $req->HardwareId)
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10')
                ->orderBy($sortMonitors["Column"], $sortMonitors["Value"])
                ->get();
            $inputs = DB::table($this->ocsDbName . '.inputs as i')
                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma", "ma.EntityId", "i.ID")
                ->leftJoin($this->apiDbName . self::ITEMTECH_ALAIS, 'it.ItemTechId', 'ma.ItemTechId')
                ->leftJoin($this->apiDbName . ITEMTECHHIERARCHY_ALIAS, function ($q) {
                    $q->on('ith.ItemTechChildId', 'it.ItemTechId')
                        ->whereNotNull('ith.ItemTechParentId');
                })
                ->leftJoin($this->apiDbName . '.' . BRAND_PRODUCT_MASTER_ALIAS, function ($q) {
                    $q->on('bpm.ProductId', '=', 'i.CAPTION');
                })
                ->leftJoin($this->apiDbName . ITEMTECH_ALAIS_ITS, function ($q) use ($userClientLink) {
                    $q->on('its.BrandProductId', 'bpm.BrandProductId')
                        ->where('its.ClientId', $userClientLink->ClientId);
                })
                ->where(fn($q) => $q->where('it.ClientId', $userClientLink->ClientId)->orWhere('it.ClientId', null))
                ->selectRaw(
                    'i.*,
                    (case when it.ItemTechId is null then its.ItemTechId else it.ItemTechId end) as ItemTechId,
                    (case when it.AssetId is null then its.AssetId else it.AssetId end) as AssetId,
                    max((case when ith.ItemTechParentId = ? then true else false end)) as IsChild',
                    [$req->ItemTechParentId]
                )
                ->where('i.HARDWARE_ID', $req->HardwareId)
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11')
                ->orderBy($sortInputDevices["Column"], $sortInputDevices["Value"])
                ->get();
            $printers = DB::table($this->ocsDbName . '.printers as p')
                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma", "ma.EntityId", "p.ID")
                ->leftJoin($this->apiDbName . self::ITEMTECH_ALAIS, 'it.ItemTechId', 'ma.ItemTechId')
                ->leftJoin($this->apiDbName . ITEMTECHHIERARCHY_ALIAS, function ($q) {
                    $q->on('ith.ItemTechChildId', 'it.ItemTechId')
                        ->whereNotNull('ith.ItemTechParentId');
                })
                ->leftJoin($this->apiDbName . '.' . BRAND_PRODUCT_MASTER_ALIAS, function ($q) {
                    $q->on('bpm.ProductId', '=', 'p.NAME');
                })
                ->leftJoin($this->apiDbName . ITEMTECH_ALAIS_ITS, function ($q) use ($userClientLink) {
                    $q->on('its.BrandProductId', 'bpm.BrandProductId')
                        ->where('its.ClientId', $userClientLink->ClientId);
                })
                ->where(fn($q) => $q->where('it.ClientId', $userClientLink->ClientId)->orWhere('it.ClientId', null))
                ->selectRaw(
                    'p.*,
                    (case when it.ItemTechId is null then its.ItemTechId else it.ItemTechId end) as ItemTechId,
                    (case when it.AssetId is null then its.AssetId else it.AssetId end) as AssetId,
                    max((case when ith.ItemTechParentId = ? then true else false end)) as IsChild',
                    [$req->ItemTechParentId]
                )
                ->where('p.HARDWARE_ID', $req->HardwareId)
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15')
                ->orderBy($sortPrinters["Column"], $sortPrinters["Value"])
                ->get();
            $modems = DB::table($this->ocsDbName . '.modems')
                ->selectRaw('*, false as Added')
                ->where('HARDWARE_ID', $req->HardwareId)
                ->orderBy($sortModems["Column"], $sortModems["Value"])
                ->get();
            return [
                'pda' => [],
                'monitors' => $monitors,
                'inputDevices' => $inputs,
                'printers' => $printers,
                'modems' => $modems
            ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****getDevicesDetails::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * fetch agent installed asset bios, proces
     */
    private function getNetworkDetails($req) {
        try {
            $sort = getSorting($req->Sort, 'DESCRIPTION', 'asc');
            $networks = DB::connection('mysql_ocs')
                ->table($this->ocsDbName . '.networks')
                ->selectRaw("
                    MAX(DESCRIPTION) AS DESCRIPTION,
                    MAX(HARDWARE_ID) AS HARDWARE_ID,
                    MAX(ID) AS  ID,
                    IPADDRESS,
                    MAX(IPDHCP) AS IPDHCP,
                    MAX(IPGATEWAY) AS IPGATEWAY,
                    MAX(IPMASK) AS IPMASK,
                    MAX(IPSUBNET) AS IPSUBNET,
                    MACADDR,
                    MAX(MTU) AS MTU,
                    MAX(SPEED) AS SPEED,
                    MAX(STATUS) AS STATUS,
                    MAX(TYPE) AS TYPE,
                    MAX(TYPEMIB) AS TYPEMIB,
                    MAX(VIRTUALDEV) AS VIRTUALDEV
                ")
                ->where('HARDWARE_ID', $req->HardwareId)
                ->groupBy('IPADDRESS', 'MACADDR')
                ->orderBy($sort["Column"], $sort["Value"])
                ->get();
            return [
                'networks' => $networks
            ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****getNetworkDetails::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * created assets brand data
     */
    private function createdAssetProducts() {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            return ItemTech::join('BrandProductMaster as bpm', 'bpm.BrandProductId', '=', 'ItemTech.BrandProductId')
                ->where('ItemTech.ItemTechStatus', ACTIVE)
                ->where('ItemTech.ClientId', $userClientLink->ClientId)
                ->where('ItemTech.TechTypesId', ItemTech::HARDWARE)
                ->select('ProductId', 'bpm.BrandProductId')
                ->whereNotIn('LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::CANCELLED])
                ->orderBy('ProductId')
                ->distinct()
                ->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****createdAssetProducts::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * created assets brand data
     */
    private function createdAssetBrands() {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            return ItemTech::join('Brand as b', 'b.BrandId', '=', 'ItemTech.BrandId')
                ->where('ItemTech.ItemTechStatus', ACTIVE)
                ->where('ItemTech.ClientId', $userClientLink->ClientId)
                ->where('ItemTech.TechTypesId', ItemTech::HARDWARE)
                ->whereNotIn('LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::CANCELLED])
                ->distinct()
                ->orderBy('BrandName', 'ASC')
                ->pluck('BrandName')
                ->toArray();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****createdAssetBrands::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * created assets brand data
     */
    private function createdAssetDepartments() {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            return ItemTech::join('Department as d', 'd.DepartmentId', '=', 'ItemTech.DepartmentId')
                ->where('ItemTech.ItemTechStatus', ACTIVE)
                ->where('ItemTech.ClientId', $userClientLink->ClientId)
                ->where('ItemTech.TechTypesId', ItemTech::HARDWARE)
                ->whereNotIn('LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::CANCELLED])
                ->select('d.DepartmentId', 'd.DepartmentName')
                ->orderBy('DepartmentName', 'ASC')
                ->distinct()
                ->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****createdAssetDepartments::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * created assets brand data
     */
    private function createdAssetLocations() {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            return ItemTech::join('AddressBook as ab', 'ab.AddressBookId', '=', 'ItemTech.AddressBookId')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->where('ItemTech.ItemTechStatus', ACTIVE)
                ->where('ItemTech.ClientId', $userClientLink->ClientId)
                ->where('ItemTech.TechTypesId', ItemTech::HARDWARE)
                ->whereNotIn('LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::CANCELLED])
                ->distinct()
                ->orderBy('LocationTypeName', 'ASC')
                ->pluck('LocationTypeName')
                ->toArray();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****createdAssetLocations::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * list network discovered assets with tag name
     */
    private function agentsAndAssets($req) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $perPage = $req->PerPage ?? ItemTech::PAGE_COUNT_10;
            $page = $req->page ?? 1;

            // Calculate offset
            $offset = ($page - 1) * $perPage;

            $totalCount = DB::table("{$this->ocsDbName}.accountinfo as ai")
                               ->join("{$this->ocsDbName}.tag_client_link as tcl", "tcl.TAG", "ai.TAG")
                               ->where('tcl.CLIENTID', auth('api')->user()->userClientLink->ClientId)
                               ->distinct('HARDWARE_ID')->count();

            $accountInfoQuery = "
                SELECT
                    tcl.CLIENTID,
                    ai.HARDWARE_ID,
                    tcl.TAG
                FROM {$this->ocsDbName}.accountinfo AS ai
                INNER JOIN {$this->ocsDbName}.tag_client_link AS tcl
                    ON tcl.TAG = ai.TAG
                WHERE tcl.CLIENTID = {$clientId}
                ORDER BY HARDWARE_ID ASC
                LIMIT {$perPage} OFFSET {$offset}
            ";

            $installedAgents = DB::table(DB::raw("({$accountInfoQuery}) as ai"))
                ->leftJoin("{$this->ocsDbName}.bios as b", "b.HARDWARE_ID", "ai.HARDWARE_ID")
                ->leftJoin("{$this->ocsDbName}.hardware as h", "h.ID", "ai.HARDWARE_ID")
                ->leftJoinSub(function ($query) {
                    $query->select('n1.HARDWARE_ID', 'n1.MACADDR', 'n1.IPADDRESS')
                        ->from("{$this->ocsDbName}.networks as n1")
                        ->whereRaw("n1.ID = (
                            SELECT MIN(n2.ID)
                            FROM {$this->ocsDbName}.networks as n2
                            WHERE n2.HARDWARE_ID = n1.HARDWARE_ID
                            AND n2.IPMASK <> 'ffff:ffff:ffff:ffff::'
                            AND n2.MACADDR <> '00:00:00:00:00:00'
                            AND (n2.MACADDR REGEXP '^([0-9a-fA-F]{2}:){5}[0-9a-fA-F]{2}$'
                                AND NOT n2.MACADDR REGEXP '^([0-9a-fA-F]{2}):\\1:\\1:\\1:\\1:\\1$')
                        )");
                }, 'n', 'n.HARDWARE_ID', '=', 'ai.HARDWARE_ID')
                ->leftJoin($this->ocsInternalDbName . '.ip_discovery as ip', function ($join) {
                    $join->on('ip.HARDWARE_ID', '=', 'ai.HARDWARE_ID')
                        ->where(macAddressFilter('MAC'));
                })
                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma", function ($join) {
                    $join->on('ma.EntityId', '=', 'ai.HARDWARE_ID')
                        ->where('ma.MatchedAssetsStatus', ACTIVE)
                        ->where('ma.DataSourceId', OCS_AGENT_SOURCE_ID);
                })
                ->leftJoin("{$this->apiDbName}.ItemTech as it", "it.ItemTechId", "ma.ItemTechId")
                ->selectRaw("n.MACADDR as Id,
                    ai.HARDWARE_ID as HardwareId,
                    ai.TAG as Tag,
                    h.USERID as ConnectedUser,
                    h.NAME as HostName,
                    h.WORKGROUP as WorkGroup,
                    h.OSNAME as OSName,
                    n.IPADDRESS as IPAddress,
                    n.MACADDR as MacAddress,
                    count(distinct ip.MAC) as IPDiscoveredAssets,
                    it.AssetId as AssetId,
                    b.SMODEL AS Model,
                    b.SSN as SerialNumber,
                    h.LASTDATE,
                    (select cpus.TYPE from " . $this->ocsDbName
                    . ".cpus where (cpus.HARDWARE_ID = h.ID) limit 1) AS Processor,
                    ai.HARDWARE_ID as EntityId,
                    1 as DataSourceId,
                    (case when ((b.SMANUFACTURER is null) or (b.SMANUFACTURER = ''))
                        then ifnull((select MacAddresses.CompanyName from "
                    . $this->ocsDbName
                    . ".MacAddresses where
                        ((MacAddresses.MacAddress like concat('%',substr(n.MACADDR,1,8),'%'))
                        or (MacAddresses.MacAddress like concat('%',substr(n.MACADDR,1,11),'%'))
                        or (MacAddresses.MacAddress like concat('%',substr(n.MACADDR,1,14),'%')))),
                        'Private') else b.SMANUFACTURER end) AS Brand,
                    500 as Capacity")
                ->groupByRaw('1,2,3,4,5,6,7,8,9,11,12,13,15,16')
                ->orderBy('ai.HARDWARE_ID', 'ASC')->get()->groupBy('Tag');

            // Return paginated response with grouped data
            return [
                'data' => $installedAgents,
                'total' => $totalCount
            ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****agentsAndAssets::{$this->fileName}"); //NOSONAR
        }
    }
    /**
     * list network discovered assets with tag name
     */
    private function ipDiscoveredAssets($request, $hardwareId) {
        try {
            return DB::table($this->ocsDbName . '.netmap as nm')
                ->leftJoin(
                    $this->ocsDbName
                        . MATCHED_ASSETS_ALIAS,
                    function ($join) {
                        $join->on('ma.ENTITYID', '=', 'nm.MAC')
                            ->where('ma.STATUS', ACTIVE);
                    }
                )
                ->leftJoin(config('database.connections.mysql.database')
                    . self::ITEMTECH_ALAIS, 'it.ItemTechId', 'ma.ITEMTECHID')
                ->when(
                    $request->SearchInput,
                    fn($q) => $q->where(fn($q) => $q
                        ->where('nm.TAG', 'like', "%{$request->SearchInput}%")
                        ->orWhere('nm.IP', 'like', "%{$request->SearchInput}%")
                        ->orWhere('nm.MAC', 'like', "%{$request->SearchInput}%")
                        ->orWhere('nm.MASK', 'like', "%{$request->SearchInput}%")
                        ->orWhere('it.AssetId', 'like', "%{$request->SearchInput}%"))
                )
                ->selectRaw("
                    nm.MAC as Id,
                    nm.HARDWARE_ID as HardwareId,
                    nm.TAG as Tag,
                    nm.IP as IPAddress,
                    nm.MAC as MacAddress,
                    nm.MASK,
                    it.AssetId as AssetId,
                    NULL AS Processor,
                    NULL AS Capacity,
                    ifnull((select MacAddresses.CompanyName from "
                    . $this->ocsDbName
                    . ".MacAddresses where
                        ((MacAddresses.MacAddress like concat('%',substr(nm.MAC,1,8),'%'))
                        or (MacAddresses.MacAddress like concat('%',substr(nm.MAC,1,11),'%'))
                        or (MacAddresses.MacAddress like concat('%',substr(nm.MAC,1,14),'%')))),'Private') AS Brand")
                ->where('nm.HARDWARE_ID', $hardwareId)
                ->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****ipDiscoveredAssets::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * This function is used to handle the generation of alerts during the download or installation of the agent.
     * Additionally, it is used for the insertion of Tag names into a TagClientLink table.
     */
    public function generateAlertAndUpdateTag($details, $osType = null) {
        try {
            $token = $details->Token ?? null;
            $tagName = $details->Tag ?? null;
            $osType = $details->osType ? $details->osType : $osType;
            $assetDiscoveryToken = config('app.asset_discovery_token');

            // Check if the request is from an agent script and verify its auth token
            if ($token !== null && $token != $assetDiscoveryToken) {
                return "false";
            }

            if ($token != null) {
                // Extracting tag details
                //list($tagName, $userId) = explode("ID", $tagName);
                list(, $clientId) = explode("-", $tagName);

                // Inserting tag name for installed agent
                $alertSourceType = TagClientLink::ALERT_SOURCE_TYPE_FOR_INSTALLED;

                // Update the tag status
                TagClientLink::where('TAG', $tagName)->update(['STATUS' => ACTIVE]);
            } else {
                $clientId = $details->ClientId;
                $alertSourceType = TagClientLink::ALERT_SOURCE_TYPE_FOR_DOWNLOADED;
            }

            // Dispatch system alert
            SystemAlert::dispatch($clientId, '', $alertSourceType, '', '', $osType);
            return true;
        } catch (\Exception $e) {
            Log::info("Error while generate alert and update tag: " . $e->getMessage());
            return "false";
        }
    }

    /**
     * list network discovered assets with tag name
     */
    public function unMatchAssets($req) {
        try {
            $item = ItemTech::find($req->ItemTechId);
            $attributes = TechAttributes::where('AttributeName', MAC_ADDRESS)
                ->orWhere('AttributeName', TechAttributes::COMPUTER_HOSTNAME)
                ->orWhere('AttributeName', TechAttributes::SERIAL_NO)
                ->pluck('AttributeName', 'TechAttributesId')->toArray();
            foreach ($attributes as $attributeId => $attributeName) {
                $attribute = ItemTechAttributes::where([
                    'ItemTechId' => $req->ItemTechId,
                    'AttributeId' => $attributeId
                ]);
                // containing the current value of the attribute
                $currentValue = $attribute->first();
                $previousValue = ItemTechLog::where([
                    'ItemTechId' => $req->ItemTechId,
                    'AreaChanged' => $attributeName,
                ])->orderBy('Id', 'ASC')->first();
                if ($currentValue) {
                    $itemUpdate = $attribute->update([
                        'TechAttributeValue' => $previousValue->OldValue ?? ""
                    ]);
                    // checking if value updated or not and the new value is different from the old value
                    if (
                        $itemUpdate &&
                        $previousValue &&
                        $currentValue->TechAttributeValue != $previousValue->OldValue
                    ) {
                        Technology::insertInLog(
                            $req->ItemTechId,
                            $attributeName,
                            $item->LifeCycleStatusId,
                            $item->Comment,
                            $item->UpdatedBy,
                            $item->UpdatedAt,
                            $currentValue->TechAttributeValue ?? '',
                            $previousValue->OldValue,
                            null,
                            null,
                            1
                        );
                    }
                }
            }
            $itemTechMacSourceLinkIds = DB::table('ItemTechMacSourceLink as itmsl')
                ->join('MacAddressItemTechLink as macitl', 'itmsl.MacAddressItemTechLinkId', '=', 'macitl.MacAddressItemTechLinkId')
                ->where('macitl.ItemTechId', $req->ItemTechId)
                ->where('itmsl.DataSourceId', OCS_AGENT_SOURCE_ID)
                ->pluck('itmsl.MacAddressItemTechLinkId');
            DB::table('MacAddressItemTechLink')
                ->whereIn('MacAddressItemTechLinkId', $itemTechMacSourceLinkIds)
                ->update(['Status' => ItemTech::DELETED]);
            DB::table('ItemTechMacSourceLink')
                ->whereIn('MacAddressItemTechLinkId', $itemTechMacSourceLinkIds)
                ->update(['Status' => ItemTech::DELETED]);
            return DB::table(MATCHED_ASSETS)
                ->where('ItemTechId', $req->ItemTechId)
                ->where('EntityId', $req->EntityId)
                ->where('DataSourceId', $req->DataSourceId)
                ->update([
                    MA_STATUS => ItemTech::DELETED,
                    'DeletedAt' => Carbon::now('UTC'),
                    'UpdatedBy' => auth('api')->user()->UserId
                ]);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****unMatchAssets::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * This function is used to insert tags retrieved from the agent.
     */
    public function insertTagValue($request) { //NOSONAR
        try {
            // Begin transaction
            DB::beginTransaction();

            // Fetching values from the request
            $clientId = $request->ClientId;
            $scriptVersion = $request->Version;
            $userId = $request->UserId;

            // Checking if ClientId and UserId are valid
            $isClientIdValid = DB::table('UserClientLink')
                ->where(['ClientId' => $clientId, 'UserId' => $userId])
                ->exists();
            if (!$isClientIdValid) {
                return "false";
            }

            $tableName = config('database.connections.mysql_ocs.database') . '.tag_client_link';

            // Inserting data and getting the inserted ID
            $tagClientLinkId = DB::table($tableName)->insertGetId([
                'TAG' => '',
                'CLIENTID' => $clientId,
                'INCREMENT_ID' => DB::raw("
                        (
                            SELECT COUNT(tcl2.CLIENTID) + 1 FROM $tableName tcl2 WHERE tcl2.CLIENTID = $clientId
                        )
                    "),
                'VERSION' => $scriptVersion,
                'STATUS' => IN_PROGRESS,
                'CREATED_BY' => $userId,
                'UPDATED_BY' => $userId
            ]);

            // Check if data inserted or not
            if ($tagClientLinkId) {
                DB::commit();

                // Retrieve company name and INCREMENT_ID
                $result = DB::table("$tableName as tcl")
                    ->join(
                        config('database.connections.mysql.database') . '.CompanyClientLink as ccl',
                        'ccl.ClientId',
                        '=',
                        'tcl.ClientId'
                    )
                    ->join(
                        config('database.connections.mysql.database') . '.Company as c',
                        'c.CompanyId',
                        '=',
                        'ccl.CompanyId'
                    )
                    ->where('tcl.ID', $tagClientLinkId)
                    ->select('c.CompanyName', 'tcl.INCREMENT_ID')
                    ->first();
                $tagName = sprintf(
                    '%s-%s-%d',
                    str_replace(' ', '_', strtolower($result->CompanyName)),
                    $clientId,
                    $result->INCREMENT_ID
                );
                TagClientLink::where('ID', $tagClientLinkId)->update(['TAG' => $tagName]);
                return $tagName;
            }
            DB::rollBack();
            return "false";
        } catch (\Exception $e) {
            Log::info("Error while saving the tag name from script file -> " . $e->getMessage());
            return "error";
        }
    }

    /**
     * fetch agent installed asset installed software details
     */
    private function fetchCVEDataReportingByComputer($req) {
        try {
            $sort = getSorting($req->Sort, 'CVSS', 'desc');
            $rankedCveData = $this->getRankedCveData();
            return DB::table(DB::raw("({$rankedCveData}) as ranked_cve"))
                ->join($this->ocsInternalDbName
                    . CVE_SEARCH_COMPUTER_ALIAS, function ($join) {
                    $join->on('cve.ID', '=', 'ranked_cve.ID')
                        ->where('ranked_cve.rn', '=', DB::raw(1));
                })
                ->join($this->ocsDbName . '.hardware as h', 'h.ID', 'ranked_cve.HARDWARE_ID')
                ->join($this->ocsDbName . '.software_name as sn', 'sn.NAME', 'cve.SOFTWARE_NAME')
                ->join($this->ocsDbName . '.software_version as sv', 'sv.VERSION', 'cve.VERSION')
                ->join($this->ocsDbName . '.software as s', function ($join) {
                    $join->on('s.NAME_ID', '=', 'sn.ID')
                        ->on('s.VERSION_ID', '=', 'sv.ID')
                        ->on('s.HARDWARE_ID', '=', 'cve.HARDWARE_ID');
                })
                ->leftJoin($this->ocsDbName . '.networks as n', function ($q) {
                    $q->on('n.HARDWARE_ID', '=', 'cve.HARDWARE_ID')
                        ->on('n.IPADDRESS', '=', DB::raw('trim(SUBSTRING_INDEX(`h`.`IPADDR`, "/", 1))'));
                })
                ->leftJoin(
                    "{$this->apiDbName}.MatchedAssets as ma",
                    function ($join) {
                        $join->on('ma.EntityId', '=', 'h.ID')
                            ->where(MA_STATUS, ACTIVE);
                    }
                )
                ->leftJoin($this->apiDbName . self::ITEMTECH_ALAIS, 'it.ItemTechId', 'ma.ItemTechId')
                ->when(
                    $req->SearchInput,
                    fn($q) => $q->where(fn($q) => $q
                        ->where('cve.HARDWARE_NAME', 'like', "%{$req->SearchInput}%")
                        ->orWhere('cve.VERSION', 'like', "%{$req->SearchInput}%")
                        ->orWhere('it.AssetId', 'like', "%{$req->SearchInput}%"))
                )
                ->where(DB::raw('CAST(cve.CVSS AS DECIMAL(10,2))'), '>', 6.9)
                ->selectRaw('cve.*, s.ID as SoftwareId, it.AssetId, it.ItemTechId')
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17')
                ->orderBy(
                    $sort["Column"] == 'CVSS' ? DB::raw('CAST(cve.CVSS AS DECIMAL(10,2))') : $sort["Column"],
                    $sort["Value"]
                )
                ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****fetchCVEDataReportingByComputer::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * fetch agent installed asset installed software details
     */
    private function fetchCVEDataReportingBySoftware($req) {
        try {
            $sort = getSorting($req->Sort, 'CVSS', 'desc');
            $rankedCveData = $this->getRankedCveData();
            return DB::table(DB::raw("({$rankedCveData}) as ranked_cve"))
                ->join($this->ocsInternalDbName
                    . CVE_SEARCH_COMPUTER_ALIAS, function ($join) {
                    $join->on('cve.ID', '=', 'ranked_cve.ID')
                        ->where('ranked_cve.rn', '=', DB::raw(1));
                })
                ->join($this->ocsDbName . '.software_name as sn', 'sn.NAME', 'cve.SOFTWARE_NAME')
                ->join($this->ocsDbName . '.software_version as sv', 'sv.VERSION', 'cve.VERSION')
                ->join($this->ocsDbName . '.software as s', function ($join) {
                    $join->on('s.NAME_ID', '=', 'sn.ID')
                        ->on('s.VERSION_ID', '=', 'sv.ID')
                        ->on('s.HARDWARE_ID', '=', 'cve.HARDWARE_ID');
                })
                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma", function ($q) {
                    $q->on('ma.EntityId', '=', 's.ID')
                        ->where('ma.DataSourceId', '=', OCS_SOFTWARE_SOURCE_ID)
                        ->where(MA_STATUS, ACTIVE);
                })
                ->leftJoin($this->apiDbName . self::ITEMTECH_ALAIS, 'it.ItemTechId', 'ma.ItemTechId')
                ->when(
                    $req->SearchInput,
                    fn($q) => $q->where(fn($q) => $q
                        ->where('cve.SOFTWARE_NAME', 'like', "%{$req->SearchInput}%")
                        ->orWhere('cve.VERSION', 'like', "%{$req->SearchInput}%")
                        ->orWhere('it.AssetId', 'like', "%{$req->SearchInput}%"))
                )
                ->selectRaw('
                    cve.CVE,
                    cve.CVSS,
                    cve.LINK,
                    cve.PUBLISHER,
                    cve.SOFTWARE_NAME,
                    cve.VERSION,
                    group_concat(cve.HARDWARE_ID) as HARDWARE_ID,
                    group_concat(s.ID) as SoftwareId,
                    it.AssetId,
                    it.ItemTechId
                ')
                ->groupByRaw('
                    cve.CVE,
                    cve.CVSS,
                    cve.LINK,
                    cve.PUBLISHER,
                    cve.SOFTWARE_NAME,
                    cve.VERSION,
                    it.AssetId,
                    it.ItemTechId
                ')
                ->orderBy(
                    $sort["Column"] == 'CVSS' ? DB::raw('CAST(cve.CVSS AS DECIMAL(10,2))') : $sort["Column"],
                    $sort["Value"]
                )
                ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****fetchCVEDataReportingBySoftware::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * fetch agent installed asset installed software details
     */
    private function fetchSoftwareCVEDataReporting($req) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $sort = getSorting($req->Sort, 'CVSS', 'desc');
            $subQuery = "
                SELECT
                    tcl.CLIENTID,
                    cve.*,
                    ROW_NUMBER() OVER (
                        PARTITION BY cve.HARDWARE_ID, cve.SOFTWARE_NAME, cve.VERSION
                        ORDER BY CAST(cve.CVSS AS DECIMAL(10, 2)) DESC
                    ) AS rn
                FROM {$this->ocsInternalDbName}.cve_search_computer AS cve
                INNER JOIN {$this->ocsDbName}.accountinfo AS ai
                    ON cve.HARDWARE_ID = ai.HARDWARE_ID
                INNER JOIN {$this->ocsDbName}.tag_client_link AS tcl
                    ON tcl.TAG = ai.TAG
                WHERE tcl.CLIENTID = {$clientId}
            ";
            return DB::table($this->ocsDbName . '.software as s')
                ->join($this->ocsDbName . '.software_name as sn', 'sn.ID', 's.NAME_ID')
                ->join($this->ocsDbName . '.software_version as sv', 'sv.ID', 's.VERSION_ID')
                ->leftJoin(DB::raw("({$subQuery}) as cve"), function ($join) {
                    $join->on('cve.SOFTWARE_NAME', '=', 'sn.NAME')
                        ->on('cve.VERSION', '=', 'sv.VERSION')
                        ->on('cve.HARDWARE_ID', '=', 's.HARDWARE_ID')
                        ->where('cve.rn', '=', DB::raw(1));
                })
                ->where('s.ID', $req->SoftwareId)
                ->selectRaw('cve.*, s.ID as SoftwareId')
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17')
                ->orderBy(
                    $sort["Column"] == 'CVSS' ? DB::raw('CAST(cve.CVSS AS DECIMAL(10,2))') : $sort["Column"],
                    $sort["Value"]
                )
                ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****fetchSoftwareCVEDataReporting::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * fetch auto created assets
     */
    private function getAutoCreatedAssets($req) {
        try {
            $sort = getSorting($req->Sort, 'Tag', 'asc');
            $user = auth('api')->user();
            $userClient = $user->userClientLink;
            return DB::connection()->query()->fromSub(function ($query) use ($userClient) {
                $query->from('v_ItemTech as vit')
                    ->join('ItemTechLog as itl', function ($join) {
                        $join->on('itl.ItemTechId', '=', 'vit.ItemTechId')
                            ->where('itl.Comment', __('message.asset_from_aad', ['name' => 'created']))
                            ->where('AreaChanged', 'Created At');
                    })
                    ->join('BrandProductMaster as bpm', 'bpm.BrandProductId', '=', 'vit.BrandProductId')
                    ->joinSub(function ($query) {
                        $query->select(
                            'MatchedAssetsId',
                            'EntityId',
                            'ItemTechId',
                            'DataSourceId',
                            'MatchedAssetsStatus',
                            DB::raw('ROW_NUMBER() OVER (PARTITION BY ItemTechId ORDER BY UpdatedAt DESC) AS rn')
                        )->from(MATCHED_ASSETS);
                    }, 'ma', function ($join) {
                        $join->on('ma.ItemTechId', '=', 'vit.ItemTechId')
                            ->where('ma.MatchedAssetsStatus', ACTIVE)
                            ->whereIn('ma.DataSourceId', [OCS_AGENT_SOURCE_ID, OCS_SOFTWARE_SOURCE_ID])
                            ->where('ma.rn', '=', 1);
                    })
                    ->leftJoin("{$this->ocsDbName}.software as s", function ($join) {
                        $join->on('ma.EntityId', '=', 's.ID')
                            ->where('ma.DataSourceId', '=', OCS_SOFTWARE_SOURCE_ID);
                    })
                    ->join("{$this->ocsDbName}.accountinfo as ai", function ($join) {
                        $join->on('ai.HARDWARE_ID', '=', DB::raw('IF(s.ID IS NOT NULL, s.HARDWARE_ID, ma.EntityId)'));
                    })
                    ->where('vit.ClientId', $userClient->ClientId)
                    ->where('vit.ItemTechStatus', ItemTech::ACTIVE)
                    ->whereNotNULL('ma.MatchedAssetsId')
                    ->selectRaw('
                    vit.ItemTechId,
                    vit.ClientId,
                    ai.TAG as Tag,
                    vit.BrandName as Brand,
                    bpm.ProductId,
                    vit.AssetId,
                    (select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = vit.ItemTechId) as HostName,
                    (select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = vit.ItemTechId) as SerialNumber,
                    (select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = vit.ItemTechId) as MacAddress,
                    (select itr.TechAttributeValue from ItemTechAttributes as itr
                        join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                        where AttributeName = ? and ItemTechId = vit.ItemTechId) as ProductVersion
                ', ['Host Name', 'Serial Number', MAC_ADDRESS, 'Product Version']);
            }, 'it')
                ->when(
                    $req->SearchInput,
                    fn($q) => $q->where(fn($q) => $q->where('Tag', 'like', "%{$req->SearchInput}%")
                        ->orWhere('AssetId', 'like', "%{$req->SearchInput}%")
                        ->orWhere('ProductId', 'like', "%{$req->SearchInput}%")
                        ->orWhere('SerialNumber', 'like', "%{$req->SearchInput}%")
                        ->orWhere('HostName', 'like', "%{$req->SearchInput}%")
                        ->orWhere('MacAddress', 'like', "%{$req->SearchInput}%")
                        ->orWhere('ProductVersion', 'like', "%{$req->SearchInput}%")
                        ->orWhere('Brand', 'like', "%{$req->SearchInput}%"))
                )
                ->orderBy($sort['Column'], $sort['Value'])
                ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****getAutoCreatedAssets::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * Fetches details of discovered assets, including IP addresses discovered and SNMP.
     *
     */
    private function fetchDiscoveredAssetsListing($request) {
        try {
            $discoveredAssetsView = DB::raw("
                (
                    SELECT
                        MAX(ip.ID) AS DiscoveredAssetId,
                        ip.HARDWARE_ID AS HARDWARE_ID,
                        MAX(ip.IP) AS DefaultIpAddress,
                        ip.MAC AS DefaultMac,
                        COALESCE(MAX(mac1.CompanyName), MAX(mac2.CompanyName), MAX(mac3.CompanyName), 'Private') AS Brand,
                        MAX(ma.ItemTechId) AS ItemTechId,
                        MAX(ma.MatchType) AS MatchType,
                        MAX(it.AssetId) AS AssetId,
                        MAX(snmp.DefaultName) AS DefaultName,
                        MAX(snmp.DefaultDescription) AS DefaultDescription,
                        INET_NTOA(INET_ATON(MAX(ip.IP)) & INET_ATON(MAX(ip.MASK))) AS Subnet,
                        MAX(ip.ID) AS EntityId,
                        2 AS DataSourceId
                    FROM {$this->ocsInternalDbName}.ip_discovery AS ip
                    LEFT JOIN {$this->ocsInternalDbName}.snmp_data AS snmp ON snmp.DefaultMac = ip.MAC
                    LEFT JOIN {$this->apiDbName}.MatchedAssets AS ma ON ma.EntityId = ip.ID AND ma.DataSourceId = 2 AND ma.MatchedAssetsStatus = 'Active'
                    LEFT JOIN {$this->apiDbName}.ItemTech AS it ON it.ItemTechId = ma.ItemTechId
                    LEFT JOIN {$this->ocsDbName}.MacAddresses AS mac1 ON mac1.MacAddress = CONCAT(SUBSTR(ip.MAC, 1, 8))
                    LEFT JOIN {$this->ocsDbName}.MacAddresses AS mac2 ON mac2.MacAddress = CONCAT(SUBSTR(ip.MAC, 1, 11))
                    LEFT JOIN {$this->ocsDbName}.MacAddresses AS mac3 ON mac3.MacAddress = CONCAT(SUBSTR(ip.MAC, 1, 14))
                    GROUP BY ip.MAC, ip.HARDWARE_ID
                ) AS temp
            ");

            $hardwareId = $request->HardwareId;

            $sort = getSorting($request->Sort, 'DiscoveredAssetId', 'desc');

            $data = DB::table($discoveredAssetsView)
                ->where("HARDWARE_ID", $hardwareId)
                ->where(macAddressFilter('DefaultMac'))
                ->when(isset($request->SearchInput) && $request->SearchInput !== '',  function ($q) use ($request) {
                    $q->where(
                        fn($q) => $q->where('Brand', 'like', "%{$request->SearchInput}%")
                            ->orWhere('DefaultName', 'like', "%{$request->SearchInput}%")
                            ->orWhere('DefaultDescription', 'like', "%{$request->SearchInput}%")
                            ->orWhere('AssetId', 'like', "%{$request->SearchInput}%")
                    );
                })
                ->orderBy($sort["Column"], $sort["Value"])
                ->get();
            $res = [];
            $matchedKeys = [];

            foreach ($data as $key => $val) {
                $val->Child = [];
                for ($i = $key + 1; $i < count($data); $i++) {
                    $snmpObj = $data[$i];
                    if (
                        ($val->Brand == $snmpObj->Brand) &&
                        ($val->DefaultDescription == $snmpObj->DefaultDescription) &&
                        !in_array($snmpObj->DiscoveredAssetId, $matchedKeys)
                    ) {
                        array_push($val->Child, $snmpObj);
                        array_push($matchedKeys, $snmpObj->DiscoveredAssetId);
                    }
                }
                if (!in_array($val->DiscoveredAssetId, $matchedKeys)) {
                    $val->DeviceCount = count($val->Child);
                    array_push($res, $val);
                }
            }

            $perPage = $request->input('PerPage', ItemTech::PAGE_COUNT_10);
            return new LengthAwarePaginator(
                array_slice($res, $perPage * ($request->page - 1), $perPage),
                count($res),
                ItemTech::PAGE_COUNT_10,
                $request->page
            );
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****fetchDiscoveredAssetsListing::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * Fetches details of particular discovered asset.
     *
     */
    private function getDiscoveredAssetDetails($request) {
        try {
            $snmpTable = $this->ocsInternalDbName . '.snmp_data as snmp';
            $ipDiscoveryTable = $this->ocsInternalDbName . '.ip_discovery as ip';

            return DB::table($ipDiscoveryTable)
                ->leftJoin($snmpTable, 'snmp.DefaultMac', '=', 'ip.MAC')
                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma", function ($join) {
                    $join->on('ma.EntityId', '=', 'ip.ID')
                        ->where('ma.MatchedAssetsStatus', ACTIVE)
                        ->where('ma.DataSourceId', '2');
                })
                ->leftJoin("{$this->apiDbName}.ItemTech as it", "it.ItemTechId", "=", "ma.ItemTechId")
                ->where('ip.ID', $request->id)
                ->selectRaw("
                    ip.MAC as DefaultMac,
                    ip.IP as DefaultIpAddress,
                    ip.HARDWARE_ID,
                    snmp.DefaultDescription,
                    snmp.DefaultName,
                    snmp.DefaultGateway,
                    snmp.DefaultLocation,
                    snmp.DefaultUptime,
                    snmp.LASTDATE,
                    it.AssetId,
                    it.ItemTechId
                ")
                ->get()->toArray();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****getDiscoveredAssetDetails::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * This function is used to fetch the sub-listing of assets based on the brand and description
     */
    private function fetchAssetsSubData($req) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $itemTechId = $req->id ?? '';

            if ($req->Type == "OCS") {
                return $this->getAADAssetsWithBrand($clientId, $req);
            }

            if ($req->Type == "System") {
                return $this->getSystemAssetsWithBrand($req, $clientId, $itemTechId);
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****fetchAssetsSubData::{$this->fileName}"); //NOSONAR
        }
    }

    /**
     * Fetches details of particular discovered asset.
     * @SuppressWarnings("php:S138")
     */
    private function fetchAutoMatchedData($req) {
        try {
            // Checking if request from UI or API
            if (isset($req->UI) && isset($req->ClientId)) {
                $this->clientId = $req->ClientId; // Merge the client id from the request
            }

            $paginationData = self::getPaginationForAutoMatchedData($req);

            $ocsAgentQuery = $this->ocsAgentQuery($paginationData, $req);
            $ipDiscoveryQuery = $this->ipDiscoveryQuery($paginationData, $req);
            $snmpDiscoveryQuery = $this->snmpDiscoveryQuery($paginationData, $req);

            $ocsSubQuery1 = $ocsAgentQuery->union($ipDiscoveryQuery)->union($snmpDiscoveryQuery);

            $ocsSubQuery2 = DB::table($ocsSubQuery1, 'OCS_SUB_QUERY_1')
                ->selectRaw("
                    OCS_SUB_QUERY_1.*,
                    COALESCE(
                        NULLIF((OCS_SUB_QUERY_1.OCS_Manufacturer1), ''),
                        mac.CompanyName,
                        mac1.CompanyName,
                        mac2.CompanyName,
                        NULL
                    ) AS OCS_Manufacturer2
                ")
                ->leftJoin("{$this->ocsDbName}.MacAddresses as mac", function ($join) {
                    $join->on(DB::raw("mac.MacAddress"), "=", DB::raw("CONCAT(SUBSTR(OCS_SUB_QUERY_1.MacAddress, 1, 8))"));
                })
                ->leftJoin("{$this->ocsDbName}.MacAddresses as mac1", function ($join) {
                    $join->on(DB::raw("mac1.MacAddress"), "=", DB::raw("CONCAT(SUBSTR(OCS_SUB_QUERY_1.MacAddress, 1, 13))"));
                })
                ->leftJoin("{$this->ocsDbName}.MacAddresses as mac2", function ($join) {
                    $join->on(DB::raw("mac2.MacAddress"), "=", DB::raw("CONCAT(SUBSTR(OCS_SUB_QUERY_1.MacAddress, 1, 11))"));
                });

            $ocsSubQuery3 = DB::table($ocsSubQuery2, 'OCS_SUB_QUERY_2')
                ->select([
                    'OCS_SUB_QUERY_2.*',
                    DB::raw("COALESCE(bt.AithBrandName, OCS_Manufacturer2) as Manufacturer"),
                    DB::raw("CASE WHEN ma.MatchedAssetsId IS NOT NULL AND OCS_SUB_QUERY_2.EntityId = OCS_SUB_QUERY_2.HardwareId THEN OCS_SUB_QUERY_2.HardwareId ELSE NULL END as InvalidEntityId")
                ])
                ->leftJoin("{$this->apiDbName}.BrandTranslationMain as bt", "OCS_Manufacturer2", "=", "bt.SrcBrandName")
                ->leftJoin("{$this->apiDbName}.MacAddress as mac", "mac.MacAddress", "=", "OCS_SUB_QUERY_2.MacAddress")
                ->leftJoin("{$this->apiDbName}.MacAddressItemTechLink as mail", "mail.MacAddressId", "=", "mac.MacAddressId")
                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma", function ($join) {
                    $join->on("ma.EntityId", "=", "OCS_SUB_QUERY_2.EntityId")
                         ->whereColumn("ma.DataSourceId", "=", "OCS_SUB_QUERY_2.DataSourceId")
                         ->where(MA_STATUS, ACTIVE);

                    $join->orWhere(function ($query) {
                        $query->on("ma.ItemTechId", "=", "mail.ItemTechId")
                              ->where(MA_STATUS, ACTIVE);
                    });
                })
                ->whereNull("ma.MatchedAssetsId");

            $ocsSubQuery = DB::table($ocsSubQuery3, 'OCS_SUB_QUERY_3')
                ->whereNull("OCS_SUB_QUERY_3.InvalidEntityId")
                ->when(count($req->OCSIPAddress), fn($q) => $q->whereIn('IPAddress', $req->OCSIPAddress))
                ->when(count($req->OCSMacAddress), fn($q) => $q->whereIn('MacAddress', $req->OCSMacAddress))
                ->when(count($req->OCSTags), fn($q) => $q->whereIn('Tag', $req->OCSTags))
                ->when($req->AgentInstalled, fn($q) => $q->where('AgentInstalled', $req->AgentInstalled))
                ->when(
                    $req->OCSSearchInput,
                    fn($q) => $q->where(fn($q) =>
                    $q->where("IPAddress", "like", "%{$req->OCSSearchInput}%")
                        ->orWhere("Tag", "like", "%{$req->OCSSearchInput}%")
                        ->orWhere("MacAddress", "like", "%{$req->OCSSearchInput}%")
                        ->orWhere("Manufacturer", "like", "%{$req->OCSSearchInput}%"))
                );
            $itaSubQuery = DB::table("{$this->apiDbName}.TechAttributes as ta")
                ->selectRaw("
                    (ita.ItemTechId) AS ItemTechId,
                    MAX(CASE WHEN ta.AttributeName = 'Mac Address' THEN ita.TechAttributeValue END) AS MacAddress,
                    MAX(CASE WHEN ta.AttributeName = 'Serial Number' THEN ita.TechAttributeValue END) AS SerialNumber,
                    MAX(CASE WHEN ta.AttributeName = '{$this->hostName}' THEN ita.TechAttributeValue END) AS SystemHostName
                ")
                ->join("{$this->apiDbName}.ItemTechAttributes as ita", "ita.AttributeId", "=", "ta.TechAttributesId")
                ->join("{$this->apiDbName}.ItemTech as it", "it.ItemTechId", "=", "ita.ItemTechId")
                ->where("it.ClientId", $this->clientId)
                ->where('it.ItemTechStatus', 'Active')
                ->whereIn('AttributeName', ['Mac Address', 'Serial Number', $this->hostName])
                ->groupBy('ita.ItemTechId');

            $mainQuery = DB::table($ocsSubQuery, 'OCS_SUB_QUERY')
                ->joinSub($itaSubQuery, 'ita', function ($join) {
                    $join->on('ita.MacAddress', '=', 'OCS_SUB_QUERY.MacAddress')
                        ->orOn('ita.SerialNumber', '=', 'OCS_SUB_QUERY.SerialNumber')
                        ->orOn('ita.SystemHostName', '=', 'OCS_SUB_QUERY.HostName');
                })


                // Join with ItemTech table if any condition matches
                ->join("{$this->apiDbName}.ItemTech as it", function ($join) {
                    $join->on('it.ItemTechId', '=', 'ita.ItemTechId');
                })

                // Fetch ItemTech related details
                ->leftJoin("{$this->apiDbName}.Brand as b", "b.BrandId", "=", "it.BrandId")
                ->leftJoin("{$this->apiDbName}.BrandProductMaster as bpm", "bpm.BrandProductId", "=", "it.BrandProductId")
                ->leftJoin("{$this->apiDbName}.AddressBook as ab", "ab.AddressBookId", "=", "it.AddressBookId")
                ->leftJoin("{$this->apiDbName}.LocationType as lt", "lt.LocationTypeId", "=", "ab.LocationTypeId")
                ->leftJoin("{$this->apiDbName}.Department as d", "d.DepartmentId", "=", "it.DepartmentId")
                ->leftJoin("{$this->apiDbName}.v_ItemAssigned as assign", "assign.ItemAssignedId", "=", "it.ItemAssignedId")

                ->leftJoin("{$this->apiDbName}.MatchedAssets as ma1", function ($join) {
                    $join->on("ma1.ItemTechId", "=", "it.ItemTechId")
                        ->where("ma1.MatchedAssetsStatus", "Active");
                })

                ->where('ab.DeletedAt', null)
                ->where('it.ItemTechStatus', 'Active')
                ->where('it.ClientId', $this->clientId)
                ->whereNull("ma1.MatchedAssetsId")
                ->when($req->has('SystemProduct') && count($req->SystemProduct), function ($q) use ($req) {
                    return $q->whereIn('bpm.ProductId', $req->SystemProduct);
                })
                ->when($req->has('SystemDepartment') && count($req->SystemDepartment), function ($q) use ($req) {
                    return $q->whereIn('d.DepartmentName', $req->SystemDepartment);
                })
                ->when($req->has('SystemLocation') && count($req->SystemLocation), function ($q) use ($req) {
                    return $q->whereIn('lt.LocationTypeName', $req->SystemLocation);
                })
                ->when($req->has('SystemBrand') && count($req->SystemBrand), function ($q) use ($req) {
                    return $q->whereIn('b.BrandName', $req->SystemBrand);
                })
                ->when($req->has('OCSBrand') && count($req->OCSBrand), function ($q) use ($req) {
                    return $q->whereIn('OCS_SUB_QUERY.Manufacturer', $req->OCSBrand);
                })
                ->when($req->SystemSearchInput, function ($q, $searchInput) {
                    return $q->where(function ($q) use ($searchInput) {
                        $q->where("ita.SerialNumber", "like", "%{$searchInput}%")
                            ->orWhere("ita.MacAddress", "like", "%{$searchInput}%")
                            ->orWhere("ita.SystemHostName", "like", "%{$searchInput}%")
                            ->orWhere("b.BrandName", "like", "%{$searchInput}%")
                            ->orWhere("it.AssetId", "like", "%{$searchInput}%")
                            ->orWhere("bpm.ProductId", "like", "%{$searchInput}%");
                    });
                })
                ->select([
                    'OCS_SUB_QUERY.HardwareId as OCS_HardwareId',
                    'OCS_SUB_QUERY.Tag as OCS_Tag',
                    'OCS_SUB_QUERY.ConnectedUser as OCS_ConnectedUser',
                    'OCS_SUB_QUERY.HostName as OCS_HostName',
                    'OCS_SUB_QUERY.IPAddress as OCS_IpAddress',
                    'OCS_SUB_QUERY.MacAddress as OCS_MacAddress',
                    'OCS_SUB_QUERY.Subnet as OCS_Subnet',
                    'OCS_SUB_QUERY.AgentInstalled as AgentInstalled',
                    'OCS_SUB_QUERY.ipId as OCS_ipId',
                    'OCS_SUB_QUERY.snmpId as OCS_snmpId',
                    'OCS_SUB_QUERY.ProductDescription as OCS_ProductDescription',
                    'OCS_SUB_QUERY.DefaultName as OCS_DefaultName',
                    'OCS_SUB_QUERY.SerialNumber as OCS_SerialNumber',
                    'OCS_SUB_QUERY.Manufacturer as OCS_Manufacturer',
                    'OCS_SUB_QUERY.ClientId as OCS_ClientId',
                    DB::raw("COALESCE(OCS_SUB_QUERY.Manufacturer, 'Unknown') as OCS_Brand"),
                    'OCS_SUB_QUERY.EntityId as EntityId',
                    'OCS_SUB_QUERY.DataSourceId as DataSourceId',
                    'b.BrandId as System_BrandId',
                    'it.ItemTechId as System_ItemTechId',
                    'b.BrandName as System_Brand',
                    'bpm.ProductId as System_ProductId',
                    'bpm.ProductDescription as System_ProductDescription',
                    'it.AssetId as System_AssetId',
                    'it.DepartmentId as System_DepartmentId',
                    'it.AddressBookId as System_AddressBookId',
                    'lt.LocationTypeName as System_LocationName',
                    'd.DepartmentName as System_DepartmentName',
                    'assign.AssignedName as System_AssignedName',
                    'it.ClientId as ClientId',
                    DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Mac Address' AND ItemTechId = it.ItemTechId) as System_MacAddress"),
                    DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = 'Serial Number' AND ItemTechId = it.ItemTechId) as System_SerialNumber"),
                    DB::raw("(SELECT TechAttributeValue FROM {$this->apiDbName}.ItemTechAttributes ita JOIN {$this->apiDbName}.TechAttributes ta ON ta.TechAttributesId = ita.AttributeId WHERE ta.AttributeName = '{$this->hostName}' AND ItemTechId = it.ItemTechId) as System_HostName")
                ]);

                $data = self::applyAutoMatchedFilters($mainQuery);
                $ocsAssetCount = $ocsSubQuery1->count();
                return [
                    'data' => $data,
                    'remainingCount' => ($ocsAssetCount >= $paginationData['perPage']) ? $ocsAssetCount : 0
                ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()."****fetchAutoMatchedData::{$this->fileName}"); //NOSONAR
        }
    }

    private function applyAutoMatchedFilters($mainQuery) {
        $response = DB::table($mainQuery, 'MainQuery1')
                ->selectRaw("
                    MainQuery1.*,
                    CASE WHEN (System_MacAddress = OCS_MacAddress AND System_SerialNumber = OCS_SerialNumber AND System_Brand = OCS_Manufacturer AND System_HostName = OCS_HostName AND (System_MacAddress != '' AND System_SerialNumber != '' AND System_HostName != '')) THEN 'All condition exists'
                    WHEN (System_SerialNumber = OCS_SerialNumber AND System_Brand = OCS_Manufacturer AND System_HostName = OCS_HostName AND (System_SerialNumber != '' AND System_HostName != '') AND (System_MacAddress IS NULL OR System_MacAddress = '' OR OCS_MacAddress IS NULL OR OCS_MacAddress = '')) THEN 'SerialNumber & HostName'
                    WHEN (System_SerialNumber = OCS_SerialNumber AND System_Brand = OCS_Manufacturer AND System_MacAddress = OCS_MacAddress AND System_SerialNumber != '' AND System_MacAddress != '' AND (System_HostName IS NULL OR System_HostName = '' OR OCS_HostName IS NULL OR OCS_HostName = '')) THEN 'MacAddress & SerialNumber'
                    WHEN (System_SerialNumber = OCS_SerialNumber AND System_Brand = OCS_Manufacturer AND System_SerialNumber != '' AND (System_MacAddress IS NULL OR System_MacAddress = '' OR OCS_MacAddress IS NULL OR OCS_MacAddress = '') AND (System_HostName IS NULL OR System_HostName = '' OR OCS_HostName IS NULL OR OCS_HostName = '')) THEN 'SerialNumber & Brand'
                    WHEN (System_MacAddress = OCS_MacAddress AND System_HostName = OCS_HostName AND System_MacAddress != '' AND OCS_MacAddress != '' AND System_HostName != '' AND OCS_HostName != '' AND (System_Brand IS NULL OR System_Brand = '' OR OCS_Manufacturer IS NULL OR OCS_Manufacturer = '' OR System_Brand = OCS_Manufacturer) AND (System_SerialNumber IS NULL OR System_SerialNumber = '' OR OCS_SerialNumber IS NULL OR OCS_SerialNumber = '')) THEN 'MacAddress and HostName'
                    WHEN (System_MacAddress = OCS_MacAddress AND System_MacAddress != '' AND OCS_MacAddress != '' AND (System_Brand IS NULL OR System_Brand = '' OR OCS_Manufacturer IS NULL OR OCS_Manufacturer = '' OR System_Brand = OCS_Manufacturer) AND (System_SerialNumber IS NULL OR System_SerialNumber = '' OR OCS_SerialNumber IS NULL OR OCS_SerialNumber = '') AND (System_HostName IS NULL OR System_HostName = '' OR OCS_HostName IS NULL OR OCS_HostName = '')) THEN 'MacAddress' ELSE NULL END as MatchingType"
                )
                ->havingRaw('MatchingType IS NOT NULL');
        return DB::table($response, 'MainQuery')
                ->selectRaw("
                    MAX(OCS_HardwareId) as OCS_HardwareId,
                    MAX(OCS_Tag) as OCS_Tag,
                    MAX(OCS_ConnectedUser) as OCS_ConnectedUser,
                    MAX(OCS_HostName) as OCS_HostName,
                    MAX(OCS_IpAddress) as OCS_IpAddress,
                    MAX(OCS_MacAddress) as OCS_MacAddress,
                    MAX(OCS_Subnet) as OCS_Subnet,
                    MAX(AgentInstalled) as AgentInstalled,
                    MAX(OCS_ipId) as OCS_ipId,
                    MAX(OCS_snmpId) as OCS_snmpId,
                    MAX(OCS_ProductDescription) as OCS_ProductDescription,
                    MAX(OCS_DefaultName) as OCS_DefaultName,
                    MAX(OCS_SerialNumber) as OCS_SerialNumber,
                    MAX(OCS_Manufacturer) as OCS_Manufacturer,
                    MAX(OCS_ClientId) as OCS_ClientId,
                    MAX(OCS_Brand) as OCS_Brand,
                    MAX(EntityId) as EntityId,
                    MAX(DataSourceId) as DataSourceId,
                    MAX(System_BrandId) as System_BrandId,
                    System_ItemTechId,
                    MAX(System_Brand) as System_Brand,
                    MAX(System_ProductId) as System_ProductId,
                    MAX(System_ProductDescription) as System_ProductDescription,
                    MAX(System_AssetId) as System_AssetId,
                    MAX(System_DepartmentId) as System_DepartmentId,
                    MAX(System_AddressBookId) as System_AddressBookId,
                    MAX(System_LocationName) as System_LocationName,
                    MAX(System_DepartmentName) as System_DepartmentName,
                    MAX(System_AssignedName) as System_AssignedName,
                    MAX(ClientId) as ClientId,
                    MAX(System_MacAddress) as System_MacAddress,
                    MAX(System_SerialNumber) as System_SerialNumber,
                    MAX(System_HostName) as System_HostName,
                    MAX(MatchingType) as MatchingType
            ")
            ->groupByRaw('System_ItemTechId')
            ->havingRaw("COUNT(DISTINCT EntityId) = 1 AND COUNT(DISTINCT DataSourceId) = 1")
            ->get();
    }

    private function getPaginationForAutoMatchedData($req) {
        $page = $req->Page ?? 1;
        // @SuppressWarnings("php:S1067")
        if (
            count($req->OCSIPAddress) ||
            count($req->OCSMacAddress) ||
            count($req->OCSSubnet) ||
            count($req->OCSTags) ||
            $req->AgentInstalled ||
            $req->OCSSearchInput ||
            $req->SystemSearchInput
        ) {
            $perPage = 10000;
        } else {
            $perPage = $req->PerPage ?? 500;
        }
        $offset = ($page - 1) * $perPage;
        return [
            'perPage' => $perPage,
            'offset' => $offset
        ];
    }

    /**
     * @SuppressWarnings("php:S3776")
     */
    private function matchAssetsBulk($req) {
        $clientId = $req->ClientId;
        $userId = $req->UserId;
        $results = [];
        $itemTechIds = [];
        $entityIds = [];
        $techLogsForUpdating = [];
        $techLogsForCreating = [];
        $techLogsForAssetMatched = [];
        $techAttributesValues = [];
        $matchedAssetsValues = [];
        $multiMacAddressEntityIds = [];
        $assetMatchedComment = __('message.matched_discovered_asset_to_existing_asset');
        $updatedAt = Carbon::now()->toDateTimeString();
        $attributesName = [
            $this->macAddress,
            $this->hostName,
            $this->serialNumber
        ];
        try {
            // Fetch all ItemTechIds, entityIds in an array
            foreach ($req->ItemTechData as $val) {
                $itemTechIds[] = $val['ItemTechId'];
                $entityIds[] = $val['EntityId'];
            }
            $dataSourceDetails = $this->getDataSourceDetails();
            $existingMatchedAssets = $this->getExistingMatchedAssets($entityIds, $itemTechIds, $clientId);
            $getAADAttributesIds = $this->getTechAttributeDetails();
            $itemTechAttributesDetails = $this->getItemTechAttributesDetails($itemTechIds);
            $itemTechDetails = $this->getParticularSystemAssetDetails($itemTechIds);
            DB::beginTransaction();
            foreach ($req->ItemTechData as $val) {
                $val = (object)$val;

                $val->{$this->hostName} = $val->{'Host Name'} ?? null;
                $itemTechId = $val->ItemTechId;
                $entityId = $val->EntityId;

                // Checking if valid data source name is present
                $sourceName = "OCS_" . $val->EType;
                $dataSource = $dataSourceDetails->firstWhere("SourceName", $sourceName);
                if (!$dataSource) {
                    $results[] = [
                        "status" => "fail",
                        "message" => "Data Source not found."
                    ];
                    continue;
                } else {
                    $dataSourceId = $dataSource->DataSourceId;
                }

                // Checking if assets are already matched or not
                $isAssetAlreadyMatched = $existingMatchedAssets->where('EntityId', $val->EntityId)
                    ->where('ItemTechId', $itemTechId)
                    ->where('DataSourceId', $dataSourceId)
                    ->count() > 0;
                if ($isAssetAlreadyMatched) {
                    $results[] = [
                        "status" => "fail",
                        "message" => "Asset already matched."
                    ];
                    continue;
                }

                $itemTech = $itemTechDetails->where('ItemTechId', $itemTechId)->first();
                foreach ($attributesName as $attributeName) {
                    $attributeId = $getAADAttributesIds[$attributeName] ?? null;
                    if(!$attributeId) {
                        $results[] = [
                            "status" => "fail",
                            "message" => "Attribute not found."
                        ];
                        continue;
                    }
                    $systemAttributeName = "System_" . str_replace(' ', '', $attributeName);
                    $existingAttributeValue = $val->{$systemAttributeName} ?? '';
                    $newAttributeValue = $val->{$attributeName} ?? '';
                    $isAttributeCreated = $itemTechAttributesDetails->where('ItemTechId', $itemTechId)
                        ->where('AttributeId', $attributeId)
                        ->count() > 0;
                    $techAttributesValues[] = [
                        'ItemTechId' => $itemTechId,
                        'AttributeId' => $attributeId,
                        'TechAttributeValue' => $newAttributeValue
                    ];
                    if ($isAttributeCreated) {
                        $techLogsForUpdating[] = $this->getTechnologyLogsArray($itemTech, $attributeName, $existingAttributeValue, $newAttributeValue);
                    } else {
                        $techLogsForCreating[] = $this->getTechnologyLogsArray($itemTech, $attributeName, '', $newAttributeValue);
                    }
                } // End of sub-foreach loop
                $techLogsForAssetMatched[] = $this->getTechnologyLogsArray($itemTech, 'Asset Matching', '', '', $assetMatchedComment, $updatedAt);
                $matchedAssetsValues[] = $this->getMatchedAssetsArray($clientId, $itemTechId, $entityId, $dataSourceId, $userId);

                if ($dataSourceId == OCS_AGENT_SOURCE_ID) {
                    $multiMacAddressEntityIds[] = ["EntityId" => $entityId, "ItemTechId" => $itemTechId];
                }
                $results[] = [
                    "status" => "success",
                    "message" => "Asset (AssetId: {$itemTech->AssetId}) matched successfully."
                ];
            } // End of the main foreach loop that processes each record in the ItemTechData array

            // Insert values in bulk in ItemTechAttributes table
            DB::table('ItemTechAttributes')->upsert(
                $techAttributesValues,
                ['ItemTechId', 'AttributeId'], // Unique keys to check for conflicts
                ['TechAttributeValue'] // Columns to update if a conflict is found
            );

            // Insert values in bulk in MatchedAssets table
            DB::table('MatchedAssets')->upsert(
                $matchedAssetsValues,
                ['ItemTechId', 'EntityId', 'DataSourceId'], // Unique keys to check for conflicts
                ['MatchType', 'MatchedAssetsStatus', 'CreatedBy', 'UpdatedBy'] // Columns to update if a conflict is found
            );

            if (!empty($techLogsForUpdating)) {
                DB::table('ItemTechLog')->insert($techLogsForUpdating);
            }
            if (!empty($techLogsForCreating)) {
                DB::table('ItemTechLog')->insert($techLogsForCreating);
            }
            if (!empty($techLogsForAssetMatched)) {
                DB::table('ItemTechLog')->insert($techLogsForAssetMatched);
            }

            InsertMultiMacAddressJob::dispatch($multiMacAddressEntityIds, $clientId, $userId);

            DB::commit();
            return $results;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new Exception($e->getMessage() . "****matchAssetsBulk::{$this->fileName}"); //NOSONAR
        }
    }

    private function createMatchedAssets($req) {
        $userDetails = getLoggedInUserDetails();
        if (hasValue($req->ClientId)) {
            $userDetails->ClientId = $req->ClientId;
        }

        $results = [];
        $techLogs = [];
        $techAttributesValues = [];
        $matchedAssetsValues = [];
        $multiMacAddressEntityIds = [];
        $assetMatchedComment = __('message.matched_discovered_asset_to_existing_asset');
        $updatedAt = Carbon::now()->toDateTimeString();
        $updatedItemTechIds = [];

        try {
            // Fetch all required details at once
            $processedData = $this->processEntityIdsAndItemTechIds($req->Data);
            $dataSourceDetails = $this->getDataSourceDetails();
            $existingMatchedAssets = $this->getExistingMatchedAssets(
                $processedData['entityIds'],
                $processedData['itemTechIds'],
                $userDetails->ClientId
            );
            $techAttributeDetails = $this->getTechAttributeDetails(true);
            $itemTechAttributesDetails = $this->getItemTechAttributesDetails($processedData['itemTechIds']);
            $itemTechDetails = $this->getParticularSystemAssetDetails($processedData['itemTechIds']);

            DB::beginTransaction();
            foreach ($req->Data as $val) {
                $val = (object)$val;
                $itemTechId = $val->ItemTechId;
                $entityId = $val->EntityId;
                $dataSourceId = $val->DataSourceId;

                // Validate data source existence
                if (!$this->findOrError($results, $dataSourceDetails, 'DataSourceId', $dataSourceId, __('message.not_found', ['name' => 'Data Source']))) {
                    continue;
                }

                // Check if assets are already matched
                $isAssetAlreadyMatched = $this->checkAssetAlreadyMatched($results, $existingMatchedAssets, $entityId, $itemTechId, $dataSourceId);
                if ($isAssetAlreadyMatched) {
                    continue;
                }

                // Fetch ItemTech details
                $itemTech = $this->findOrError($results, $itemTechDetails, 'ItemTechId', $itemTechId, __('message.not_found', ['name' => 'ItemTech']));
                if (!$itemTech) {
                    continue;
                }

                self::prepareDataToUpdateItemTech($val, $techAttributeDetails, $itemTechAttributesDetails, $itemTech, $techAttributesValues, $techLogs, $results);

                $techLogs[] = $this->getTechnologyLogsArray($itemTech, 'Asset Matching', '', '', $assetMatchedComment, $updatedAt);
                $matchedAssetsValues[] = $this->getMatchedAssetsArray($userDetails->ClientId, $itemTechId, $entityId, $dataSourceId, $userDetails->UserId);

                if ($dataSourceId == OCS_AGENT_SOURCE_ID) {
                    $multiMacAddressEntityIds[] = ["EntityId" => $entityId, "ItemTechId" => $itemTechId];
                }

                $updatedItemTechIds[] = $itemTechId;
                $this->getSuccessResult($results, $entityId, $itemTechId);
            }
    
            // Bulk insert operations
            DB::table('ItemTechAttributes')->upsert(
                $techAttributesValues,
                ['ItemTechId', 'AttributeId'], // Unique keys to check for conflicts
                ['TechAttributeValue'] // Columns to update if a conflict is found
            );
            DB::table('MatchedAssets')->upsert(
                $matchedAssetsValues,
                ['ItemTechId', 'EntityId', 'DataSourceId'], // Unique keys to check for conflicts
                ['MatchType', 'MatchedAssetsStatus', 'CreatedBy', 'UpdatedBy'] // Columns to update if a conflict is found
            );
            if (!empty($techLogs)) {
                DB::table('ItemTechLog')->insert($techLogs);
            }
            if (!empty($updatedItemTechIds)) {
                DB::table('ItemTech')->whereIn('ItemTechId', $updatedItemTechIds)->update(['UpdatedBy' => $userDetails->UserId]);
            }
            if (!empty($multiMacAddressEntityIds)) {
                InsertMultiMacAddressJob::dispatch($multiMacAddressEntityIds, $userDetails->ClientId, $userDetails->UserId);
            }

            DB::commit();
            return $results;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new Exception($e->getMessage() . "****matchAssetsBulk::{$this->fileName}");
        }
    }

    private function prepareDataToUpdateItemTech($val, $techAttributeDetails, $itemTechAttributesDetails, $itemTech, &$techAttributesValues, &$techLogs, &$results) {
        foreach ($val as $attributeNameFromPayload => $attributeValFromPayload) {
            if (!str_starts_with($attributeNameFromPayload, "Source_")) {
                continue;
            }
            $attributeName = str_replace('Source_', '', $attributeNameFromPayload);
            $attributeId = $techAttributeDetails[$attributeName] ?? null;
            if (!$attributeId) {
                $this->getResultError($results, __('message.not_found', ['name' => "{$attributeName}"]));
                continue;
            }
            $systemAttributeValue = $val->{"System_{$attributeName}"} ?? '';
            $sourceAttributeValue = $val->{"Source_{$attributeName}"} ?? '';

            // If Source is missing, skip logging & updating
            if (empty($sourceAttributeValue)) {
                continue;
            }
            $isAttributeCreated = $itemTechAttributesDetails->where('ItemTechId', $itemTech->ItemTechId)
                ->where('AttributeId', $attributeId)
                ->count() > 0;
            $techAttributesValues[] = [
                'ItemTechId' => $itemTech->ItemTechId,
                'AttributeId' => $attributeId,
                'TechAttributeValue' => $sourceAttributeValue
            ];
            $techLogs[] = $this->getTechnologyLogsArray(
                $itemTech,
                $attributeName,
                $isAttributeCreated ? $systemAttributeValue : '',
                $sourceAttributeValue
            );
        }
    }
}
