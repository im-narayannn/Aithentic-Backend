<?php

namespace App\Services\v1;

use App\Jobs\v1\SystemAlert;
use App\Models\Alerts\Alert;
use App\Models\OCS\Account;
use App\Models\OCS\InventoriedItemTech;
use App\Models\OCS\TagClientLink;
use App\Models\OCS\UninventoriedItemTech;
use App\Models\Technology\BrandProductMaster;
use App\Models\Technology\ItemTech;
use App\Models\Technology\ItemTechAttributes;
use App\Models\Technology\ItemTechLog;
use App\Models\Technology\TechAttributes;
use App\Models\Technology\TechGroupTechTypeLink;
use App\Models\Technology\TechGroupTypeTechAttrbuteLink;
use App\Models\Technology\TechTypeTechAttributeLink;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;

use Exception;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use ZipArchive;

class OCSAgentService
{
    protected $response = [];
    protected $ocsDbName;
    protected $apiDbName;
    protected $ocsInternalDbName;

    protected $productVersionId = 15;

    public function __construct()
    {
        $this->ocsDbName = config('database.connections.mysql_ocs.database');
        $this->ocsInternalDbName = config('database.connections.mysql_internal_ocs.database');
        $this->apiDbName = config('database.connections.mysql.database');
    }

    public function getAction($request, $action, $id = null)
    {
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
                $this->response = $this->IPDiscoveredAssets($request, $id);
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
        }
        return $this->response;
    }

    /**
     * Generate ocs agent executable file
     *
     */
    private function generateExecutable($request)
    {
        try {
            $osType = $request->os;
            $parentFolder     = 'Aithentic-Agent/';

            // Logged in user details
            $user       = auth('api')->user();
            $userId = $user->UserId;
            $companyName = $user->userClientLink->userCompany->CompanyName;
            $companyName   = str_replace(' ', '_', strtolower($companyName));
            $clientId   = $user->userClientLink->ClientId;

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

            // Checking OS type
            switch ($osType) {
                case LINUX_OS:
                    // Get a pre-scripted template file from AWS s3
                    $shFileTemplatePath = $s3->temporaryUrl(
                        $parentFolder . $defaultFolder . 'aithentic-agent-linux-installer.sh',
                        now()->addMinutes(S3_EXPORT_FILE_EXP_TIME)
                    );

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
                case WINDOWS_OS:
                    // Generate config file and saved in the local storage
                    $getConfigFile = generateConfigFile(
                        $parentFolder,
                        $defaultFolder,
                        $tagPlaceholder,
                        $clientId,
                        $userId
                    );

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
                        }
                    }
                    // Upload the config file to the public bucket.
                    uploadToPublicS3Bucket($clientId, $getConfigFile->localPath);
                    unlink($getConfigFile->localPath);
                    break;
                case MAC_OS:
                    // Generate config file and saved in the local storage
                    $getConfigFile = generateConfigFile(
                        $parentFolder,
                        $defaultFolder,
                        $tagPlaceholder,
                        $clientId,
                        $userId
                    );
                    $publicBucket = Storage::disk(S3_PUBLIC_BUCKET);
                    $localScriptFilePath = $parentFolder . Carbon::now()->timestamp . '.sh';
                    $macOsScriptFile = $publicBucket->url('OCS/mac_os.sh');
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
                    $macOsZipFile = $publicBucket->url('OCS/Aithentic Agent.zip');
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
            throw new Exception($e->getMessage());
        }
    }

    /**
     * fetch assets from aithentic OCS database and aithentic database
     */
    private function fetchAssets($req)
    {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            $index = -1;
            $forceUnMatch = $req->ForceUnMatch ?? '';

            $ocsAssets = DB::table($this->ocsInternalDbName . '.v_merged_ocs_data_v1')
                ->where('ClientId', $userClientLink->ClientId)
                ->when(count($req->OCSBrand), fn ($q) => $q->whereIn('Brand', $req->OCSBrand))
                ->when(count($req->OCSSubnet), fn ($q) => $q->whereIn('Subnet', $req->OCSSubnet))
                ->when(count($req->OCSIPAddress), fn ($q) => $q->whereIn('IPAddress', $req->OCSIPAddress))
                ->when(count($req->OCSMacAddress), fn ($q) => $q->whereIn('MacAddress', $req->OCSMacAddress))
                ->when(count($req->OCSTags), fn ($q) => $q->whereIn('Tag', $req->OCSTags))
                ->when($req->AgentInstalled, fn ($q) => $q->where('AgentInstalled', $req->AgentInstalled))
                ->when(
                    $req->OCSSearchInput,
                    fn ($q) => $q->where(fn ($q) =>
                    $q->where("IpAddress", "like", "%{$req->OCSSearchInput}%")
                        ->orWhere("Tag", "like", "%{$req->OCSSearchInput}%")
                        ->orWhere("MacAddress", "like", "%{$req->OCSSearchInput}%")
                        ->orWhere("Model", "like", "%{$req->OCSSearchInput}%")
                        ->orWhere("Subnet", "like", "%{$req->OCSSearchInput}%")
                        ->orWhere("Brand", "like", "%{$req->OCSSearchInput}%"))
                );

            $storageIntervals = [
                120 => 128000,
                250 => 256000,
                370 => 384000,
                500 => 512000,
                700 => 768000,
                1000 => 1024000,
                1500 => 1536000,
                2000 => 2000000,
                2500 => 2500000,
                3000 => 3000000,
                3500 => 3500000,
                4000 => 4000000
            ]; //storage capacity we get from ocs is far from real number, so we check the interval in which it falls

            foreach ($req->OCSSortBy as $obj) {
                foreach ($obj as $key => $value) {
                    $ocsAssets->orderBy($key, $value);
                }
            }
            $ocsAssets = $ocsAssets->get();

            foreach ($ocsAssets as $asset) {
                $storageFound =  false;
                $storageKeys = array_keys($storageIntervals);
                for ($i = 0; $i < count($storageIntervals) - 1; $i++) {
                    if (
                        $asset->Capacity > $storageIntervals[$storageKeys[$i]]
                        && $asset->Capacity < $storageIntervals[$storageKeys[$i + 1]]
                    ) {
                        // convert storage to GB as BrandProductMaster table will have product storage in GB
                        $asset->Capacity = $storageKeys[$i + 1];
                        $storageFound = true;
                    }
                }

                if (!$storageFound && $asset->Capacity) {
                    $asset->Capacity /= $asset->Capacity;
                }
            }

            $createdAssets = DB::connection()->query()->fromSub(function ($query) use ($userClientLink) {
                $query->from('ItemTech')->join('Brand as b', 'b.BrandId', 'ItemTech.BrandId')
                    ->join('BrandProductMaster as bpm', 'bpm.BrandProductId', 'ItemTech.BrandProductId')
                    ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'ItemTech.AddressBookId')
                    ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                    ->join('Department as d', 'd.DepartmentId', '=', 'ItemTech.DepartmentId')
                    ->join('TechGroup as tg', 'tg.TechGroupId', '=', 'ItemTech.TechGroupId') // to be removed
                    ->where('ItemTech.ClientId', $userClientLink->ClientId)
                    ->where('ItemTech.TechTypesId', ItemTech::HARDWARE)
                    ->join('v_ItemAssigned as assign', 'assign.ItemAssignedId', '=', 'ItemTech.ItemAssignedId')
                    ->where('tg.TechGroupStatus', '<>', ItemTech::DELETED) // to be removed
                    ->selectRaw('
                        b.BrandId,
                        ItemTech.ItemTechId,
                        b.BrandName as Brand,
                        bpm.ProductId,
                        bpm.ProductDescription,
                        ItemTech.AssetId,
                        ItemTech.DepartmentId,
                        ItemTech.AddressBookId,
                        lt.LocationTypeName as LocationName,
                        d.DepartmentName,
                        assign.AssignedName,
                        ItemTech.ItemTechStatus,
                        ItemTech.LifeCycleStatusId,
                        (select itr.TechAttributeValue from ItemTechAttributes as itr
                            join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                            where AttributeName = ? and ItemTechId = ItemTech.ItemTechId) as HostName,
                        (select itr.TechAttributeValue from ItemTechAttributes as itr
                            join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                            where AttributeName = ? and ItemTechId = ItemTech.ItemTechId) as MacAddress,
                        (select itr.TechAttributeValue from ItemTechAttributes as itr
                            join TechAttributes tc on tc.TechAttributesId = itr.AttributeId
                            where AttributeName = ? and ItemTechId = ItemTech.ItemTechId) as SerialNumber
                ', ['Host Name', 'Mac Address', 'Serial Number']);
            }, 'b')
                ->when(count($req->SystemBrand), fn ($q) => $q->whereIn('Brand', $req->SystemBrand))
                ->when(count($req->SystemProduct), fn ($q) => $q->whereIn('ProductId', $req->SystemProduct))
                ->when(count($req->SystemDepartment), fn ($q) => $q->whereIn('DepartmentId', $req->SystemDepartment))
                ->when(count($req->SystemLocation), fn ($q) => $q->whereIn('LocationName', $req->SystemLocation))
                ->when(
                    $req->SystemSearchInput,
                    fn ($q) => $q->where(fn ($q) =>
                    $q->where("ProductId", "like", "%{$req->SystemSearchInput}%")
                        ->orWhere("AssetId", "like", "%{$req->SystemSearchInput}%")
                        ->orWhere("MacAddress", "like", "%{$req->SystemSearchInput}%")
                        ->orWhere("Brand", "like", "%{$req->SystemSearchInput}%"))
                )
                ->where('ItemTechStatus', ACTIVE)
                ->whereNotIn('LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::CANCELLED])
                ->whereNotIn('ItemTechId', function ($q) {
                    $q->select('ITEMTECHID')
                        ->from($this->ocsDbName
                            . '.matched_assets as ma');
                })->get();

            $matchedOcsAssets = collect();
            $matchedSystemAssets = collect();
            $unmatchedOcsAssets = collect();
            $unmatchedSystemAssets = collect();


            foreach ($createdAssets as $asset) {
                foreach ($ocsAssets as $ocsAsset) {
                    if (($asset->MacAddress == $ocsAsset->MacAddress)
                        && ($forceUnMatch != $asset->MacAddress)
                    ) {
                        if (!$matchedOcsAssets->contains($ocsAsset)) {
                            $matchedOcsAssets->add($ocsAsset);
                        }
                        $matchedSystemAssets->push($asset);
                        $index++;
                    }
                }
            }

            if ($req->SystemDisplayAssets != MATCHED_OCS_ASSETS) {
                foreach ($createdAssets as $asset) {
                    if (!$matchedSystemAssets->contains($asset)) {
                        $unmatchedSystemAssets->push($asset);
                    }
                }
            }

            $sort = [];
            foreach ($req->SystemSortBy as $obj) {
                foreach ($obj as $key => $value) {
                    array_push($sort, [$key, $value]);
                }
            }
            $unmatchedSystemAssets = $unmatchedSystemAssets->sortBy($sort);

            if ($req->OCSDisplayAssets != MATCHED_OCS_ASSETS) {
                foreach ($ocsAssets as $asset) {
                    if (!$matchedOcsAssets->contains($asset)) {
                        $unmatchedOcsAssets->push($asset);
                    }
                }
            }

            // Group unmatched system assets
            $groupedUnmatchedSA = self::groupAndCreateObject($unmatchedSystemAssets, "existingAsset");

            // Group unmatched OcsAssets
            $groupedUnmatchedOcsAsset = self::groupAndCreateObject($unmatchedOcsAssets, "ocsAssets");

            $response = [];
            $response['OCSAssets'] = $matchedOcsAssets->merge($groupedUnmatchedOcsAsset);
            $response['SystemAssets'] = $matchedSystemAssets->merge($groupedUnmatchedSA);
            $response['MatchedIndex'] = $index;

            return $response;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * This function groups data by brand and description.
     */
    private function groupAndCreateObject($assets)
    {
        try {
            $response = [];
            $groupedData = [];

            foreach ($assets as $val) {
                $key = $val->Brand . '|' . (isset($val->ProductDescription) ? $val->ProductDescription : '');
                if (!isset($groupedData[$key])) {
                    $groupedData[$key] = [
                        'count' => 0,
                        'data' => [],
                        'matchedKeys' => []
                    ];
                }
                $groupedData[$key]['count']++;
                $groupedData[$key]['data'][] = $val;
                $groupedData[$key]['macAddress'][] = $val->MacAddress ?? '';
            }

            foreach ($groupedData as $key => $data) {
                $val = (object)[
                    'Brand' => '',
                    'ProductDescription' => ''
                ];
                list($val->Brand, $val->ProductDescription) = explode('|', $key);
                $val->count = $data['count'];
                $val->data = $data['data'];
                $response[] = $val;
            }

            return $response;
        } catch (\Exception $e) {
            dd($e->getMessage());
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * fetch all brands of OCS
     */
    private function ocsFilters()
    {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            $ocsAssets = DB::table($this->ocsInternalDbName.'.v_merged_ocs_data_v1')
                            ->where('ClientId', $userClientLink->ClientId)->get();
            $brands = $ocsAssets->pluck('Brand')->unique()->sortBy('Brand')->values();
            $tags = $ocsAssets->pluck('Tag')->unique()->sortBy('Tag')->values();
            $macAddr = $ocsAssets->pluck('MacAddress')->unique()->sortBy('MacAddress')->values();
            $subnet = $ocsAssets->pluck('Subnet')->unique()->sortBy('Subnet')->values();
            $ipAddress = $ocsAssets->pluck('IPAddress')->unique()->sortBy('IPAddress')->values();

            return [
                'Brands' => $brands,
                'Tags' => $tags,
                'MacAddress' => $macAddr,
                'subnet' => $subnet,
                'ipAddress' => $ipAddress,
            ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * match OCS discovered asset with created asset
     */
    private function matchAssets($req)
    {
        try {
            // find if mac address/ host name / serial no exists for selected tech
            $matchedAssetsList = [];
            $userClientLink = auth('api')->user()->userClientLink;
            foreach($req->ItemTechData as $itemTech) {
                $itemTech = (object)$itemTech;
                $item = ItemTech::find($itemTech->ItemTechId);
                $product = BrandProductMaster::find($item->BrandProductId);
                $techGroupTypeLinkId = TechGroupTechTypeLink::where([
                    'TechGroupId' => $product->TechGroupId,
                    'TechTypesId' => $product->TechTypesId
                ])->first()->TechGroup_TechType_LinkId;
                $attributesExistsForSelectedProduct = TechGroupTypeTechAttrbuteLink::where(
                    'TechGroupTypeId', $techGroupTypeLinkId
                )->pluck('TechAttributeId')->toArray();
                $attributeExistsForSelectedType = TechTypeTechAttributeLink::where(
                    'TechTypesId', $product->TechTypesId
                )->pluck('TechAttributeId')->toArray();
                // if not then send alert to admin
                $template = DB::table('AlertTemplate')
                            ->where('AlertSourceTypeId', Alert::MAC_ATTRIBUTE_ADDED)
                            ->first();
                $attributes = TechAttributes::where('AttributeName', 'Mac Address')
                        ->orWhere('AttributeName', 'Computer/Host Name')
                        ->orWhere('AttributeName', 'Serial Number')
                        ->pluck('AttributeName', 'TechAttributesId')->toArray();
                $createdAttributes = ItemTechAttributes::where('ItemTechId', $itemTech->ItemTechId)
                        ->pluck('AttributeId')->toArray();
                foreach($attributes as $attributeId => $attributeName) {
                    if ($attributeName == 'Computer/Host Name') {
                        $attributeName = 'Host Name';
                    }
                    if($itemTech->{$attributeName}
                        && !(in_array($attributeId, $attributeExistsForSelectedType)
                        || in_array($attributeId, $attributesExistsForSelectedProduct)
                    )) {
                        if(!in_array($attributeId, $createdAttributes)) {
                            Alert::insert([
                                'ClientId' => ADMIN_CLIENT_ID,
                                'UserId' => ADMIN_CLIENT_ID,
                                'EntityId' => 0,
                                'Content' => str_replace(['<Attribute>', '<TechGroup>', '<TechType>', '<ClientName>'],
                                            [
                                                $itemTech->{$attributeName}.' '.$attributeName,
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
                                            $template->TemplateDesc),
                                'AlertSourceTypeId' => Alert::MAC_ATTRIBUTE_ADDED
                            ]);
                            $this->createOrUpdateAttributes($item, $itemTech, $attributeId, $attributeName);
                        } else {
                            $this->createOrUpdateAttributes($item, $itemTech, $attributeId, $attributeName);
                        }
                    } else {
                        if($itemTech->{$attributeName}) {
                            $this->createOrUpdateAttributes($item, $itemTech, $attributeId, $attributeName);
                        }
                    }
                }
                Technology::insertInLog(
                    $itemTech->ItemTechId,
                    'Asset Matched',
                    $item->LifeCycleStatusId,
                    __('message.matched_discovered_asset_to_existing_asset'),
                    $item->UpdatedBy,
                    $item->UpdatedAt,
                    '',
                    '',
                    null,
                    null,
                    1
                );
                $matchedAssets['MACADDR'] = $itemTech->{'Mac Address'};
                $matchedAssets['ITEMTECHID'] = $itemTech->ItemTechId;
                $matchedAssets['HARDWARE_ID'] = $itemTech->HardwareId;
                $matchedAssets['UUID'] = $itemTech->UUID;
                $matchedAssets['ENTITY'] = 'Hardware';
                $matchedAssets['ENTITYID'] = $itemTech->{'Mac Address'};
                $matchedAssets['DEVICENAME'] = $itemTech->{'Host Name'} ?? '';

                array_push($matchedAssetsList, $matchedAssets);
            }
            DB::table(config('database.connections.mysql_ocs.database').'.matched_assets')
                            ->insert($matchedAssetsList);
        } catch (\Exception $e) {
            dd($e->getMessage(), $e->getLine());
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
     /**
     * function to create or update Attributes and insert in log table for history of changes
     */
    private function createOrUpdateAttributes($item, $itemTech, $attributeId, $attributeName) {
        $attribute = ItemTechAttributes::where([
            'ItemTechId' => $itemTech->ItemTechId,
            'AttributeId' => $attributeId
        ]);
        // containing the current value of the attribute
        $currentValue = $attribute->first();
        if(!$currentValue)
        {
            $itemAssest = ItemTechAttributes::create([
                'ItemTechId' => $itemTech->ItemTechId,
                'AttributeId' => $attributeId,
                'TechAttributeValue' => $itemTech->{$attributeName}
            ]);
            if($itemAssest)
            {
                Technology::insertInLog(
                    $itemTech->ItemTechId,
                    $attributeName == 'Host Name' ? 'Computer/Host Name' : $attributeName,
                    $item->LifeCycleStatusId,
                    $item->Comment,
                    $item->UpdatedBy,
                    $item->UpdatedAt,
                    '',
                    $itemTech->{$attributeName},
                    null,
                    null,
                    1
                );
            }
        } else {
            $itemUpdate = $attribute->update([
                'TechAttributeValue' => $itemTech->{$attributeName}
            ]);
            // checking if value updated or not and the new value is different from the old value
            if($itemUpdate && $currentValue != $itemTech->{$attributeName}){
                Technology::insertInLog(
                    $itemTech->ItemTechId,
                    $attributeName == 'Host Name' ? 'Computer/Host Name' : $attributeName,
                    $item->LifeCycleStatusId,
                    $item->Comment ,
                    $item->UpdatedBy,
                    $item->UpdatedAt,
                    $currentValue,
                    $itemTech->{$attributeName},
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
    private function getHardwareDetails($req)
    {
        try {
            $tables = [
                'bios' => [
                    'table' => 'bios',
                    'defaultColumn' => 'SSN',
                ],
                'cpus' => [
                    'table' => 'processor',
                    'defaultColumn' => 'MANUFACTURER'
                ],
                'memories' => [
                    'table' => 'memory',
                    'defaultColumn' => 'CAPTION'
                ],
                'storages' => [
                    'table' => 'storage',
                    'defaultColumn' => 'NAME'
                ],
                'drives' => [
                    'table' => 'disks',
                    'defaultColumn' => 'LETTER'
                ],
                'videos' => [
                    'table' => 'videoCard',
                    'defaultColumn' => 'NAME'
                ],
                'sounds' => [
                    'table' => 'sound',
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
                $results[$tableName] = DB::table($this->ocsDbName . '.' . $tableName)
                                        ->where('HARDWARE_ID', $req->HardwareId)
                                        ->orderBy($sort["Column"], $sort["Value"])
                                        ->get();
            }

            return [
                'bios' => $results['bios'],
                'processor' => $results['processor'],
                'memory' => $results['memory'],
                'storage' => $results['storage'],
                'disks' => $results['disks'],
                'videos' => $results['videoCard'],
                'sounds' => $results['sound'],
                'slots' => $results['slots'],
                'ports' => $results['ports'],
                'controllers' => $results['controllers']
            ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * fetch agent installed asset installed software details
     */
    private function getSoftwareDetails($req)
    {
        try {
            $sort=getSorting($req->Sort, 'sp.PUBLISHER', 'asc');
            $userClientLink = auth('api')->user()->UserClientLink;
            $softwares = DB::table($this->ocsDbName.'.software as s')
                                ->leftJoin($this->ocsDbName.'.matched_assets as ma', function($q) {
                                    $q->on('ma.ENTITYID', 's.ID')
                                        ->where('ma.Status', ACTIVE);
                                })
                                ->leftJoin( $this->apiDbName.'.ItemTech as it', 'it.ItemTechId', 'ma.ITEMTECHID')
                                ->leftJoin( $this->apiDbName.'.ItemTechHierarchy as ith', function($q) {
                                    $q->on('ith.ItemTechChildId', 'it.ItemTechId')
                                        ->whereNotNull('ith.ItemTechParentId')
                                        ->where('ith.ItemTechHierarchyStatus', ACTIVE);
                                })
                                ->leftJoin($this->ocsDbName.'.software_name as sn', 'sn.ID', 's.NAME_ID')
                                ->leftJoin($this->ocsDbName.'.software_version as sv', 'sv.ID', 's.VERSION_ID')
                                ->leftJoin($this->ocsDbName.'.software_publisher as sp', 'sp.ID', 's.PUBLISHER_ID')
                                ->leftJoin( $this->apiDbName.'.BrandProductMaster as bpm', function($q) {
                                    //$q->on('bpm.BrandId', '=', 'br.BrandId')
                                    $q->on('bpm.ProductId', '=', 'sn.NAME');
                                })
                                ->leftJoin($this->ocsInternalDbName.'.cve_search_computer as cve', function($join) {
                                    $join->on('cve.SOFTWARE_NAME', '=', 'sn.NAME')
                                        ->on('cve.HARDWARE_ID', '=', 's.HARDWARE_ID')
                                        ->on('cve.VERSION', '=', 'sv.VERSION')
                                        ->whereRaw(
                                                    'cve.CVSS = (SELECT DISTINCT MAX(CAST(cve.CVSS AS DECIMAL(10,2)))
                                                    FROM '
                                                    .$this->ocsInternalDbName
                                                    .'.cve_search_computer WHERE SOFTWARE_NAME =
                                                    cve.SOFTWARE_NAME AND HARDWARE_ID = cve.HARDWARE_ID)'
                                                );
                                })
                                ->leftJoin( $this->apiDbName.'.ItemTech as its', function($q) use ($userClientLink){
                                    $q->on('its.BrandProductId', 'bpm.BrandProductId')
                                        ->where('its.ClientId', $userClientLink->ClientId)
                                        ->where('its.ItemTechStatus', '<>', ItemTech::DELETED);
                                })
                                ->leftJoin($this->apiDbName.'.ItemTechAttributes as ita', function($q){
                                    $q->on('ita.ItemTechId', 'its.ItemTechId')
                                        ->whereColumn('sv.VERSION', 'ita.TechAttributeValue')
                                        ->where('ita.AttributeId', $this->productVersionId);
                                })
                                ->where(fn($q) => $q->where('it.ClientId', $userClientLink->ClientId)
                                    ->orWhere('it.ClientId', null))
                                    ->where(fn($q) => $q->where('it.ClientId', $userClientLink->ClientId)
                                    ->orWhere('it.ClientId', null))
                                ->where(function($q) {
                                    $q->where(function($q) {
                                        $q->whereNull('its.ItemTechId')
                                        ->whereNull('ita.TechAttributeValue');
                                    })
                                    ->orWhere(function($q) {
                                        $q->whereNotNull('its.ItemTechId')
                                        ->where(function($q) {
                                            $q->whereNotNull('ita.TechAttributeValue')
                                                ->orWhere('ita.TechAttributeValue', '<>', '');
                                        })
                                        ->whereColumn('ita.TechAttributeValue', 'sv.VERSION');
                                    })
                                    ->orWhere(function($q) {
                                        $q->whereNotNull('its.ItemTechId')
                                        ->whereNotNull('it.ItemTechId');
                                    });
                                })
                                ->selectRaw('s.ID,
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
                                    fn ($q) => $q->where(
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
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * fetch agent installed asset bios, proces
     */
    private function getDevicesDetails($req)
    {
        try {
            //Get sorting values
            $sortMonitors = getSorting($req->monitors, 'MANUFACTURER', 'asc');
            $sortInputDevices = getSorting($req->inputDevices, 'TYPE', 'asc');
            $sortPrinters = getSorting($req->printers, 'NAME', 'asc');
            $sortModems = getSorting($req->modems, 'NAME', 'asc');

            $userClientLink = auth('api')->user()->UserClientLink;
            $monitors = DB::table($this->ocsDbName . '.monitors as m')
                ->leftJoin($this->ocsDbName . '.matched_assets as ma', 'ma.ENTITYID', 'm.ID')
                ->leftJoin($this->apiDbName . '.ItemTech as it', 'it.ItemTechId', 'ma.ItemTechId')
                ->leftJoin($this->apiDbName . '.ItemTechHierarchy as ith', function ($q) {
                    $q->on('ith.ItemTechChildId', 'it.ItemTechId')
                        ->whereNotNull('ith.ItemTechParentId');
                })
                ->leftJoin($this->apiDbName . '.BrandProductMaster as bpm', function ($q) {
                    $q->on('bpm.ProductId', '=', 'm.CAPTION');
                })
                ->leftJoin($this->apiDbName . '.ItemTech as its', function ($q) use ($userClientLink) {
                    $q->on('its.BrandProductId', 'bpm.BrandProductId')
                        ->where('its.ClientId', $userClientLink->ClientId);
                })
                ->where(
                    fn ($q) => $q->where(
                        'it.ClientId',
                        $userClientLink->ClientId
                    )->orWhere('it.ClientId', null)
                )
                ->selectRaw('m.*,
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
                ->leftJoin($this->ocsDbName . '.matched_assets as m', 'm.ENTITYID', 'i.ID')
                ->leftJoin($this->apiDbName . '.ItemTech as it', 'it.ItemTechId', 'm.ItemTechId')
                ->leftJoin($this->apiDbName . '.ItemTechHierarchy as ith', function ($q) {
                    $q->on('ith.ItemTechChildId', 'it.ItemTechId')
                        ->whereNotNull('ith.ItemTechParentId');
                })
                ->leftJoin($this->apiDbName . '.BrandProductMaster as bpm', function ($q) {
                    $q->on('bpm.ProductId', '=', 'i.CAPTION');
                })
                ->leftJoin($this->apiDbName . '.ItemTech as its', function ($q) use ($userClientLink) {
                    $q->on('its.BrandProductId', 'bpm.BrandProductId')
                        ->where('its.ClientId', $userClientLink->ClientId);
                })
                ->where(fn ($q) => $q->where('it.ClientId', $userClientLink->ClientId)->orWhere('it.ClientId', null))
                ->selectRaw('i.*,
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
                ->leftJoin($this->ocsDbName . '.matched_assets as m', 'm.ENTITYID', 'p.ID')
                ->leftJoin($this->apiDbName . '.ItemTech as it', 'it.ItemTechId', 'm.ItemTechId')
                ->leftJoin($this->apiDbName . '.ItemTechHierarchy as ith', function ($q) {
                    $q->on('ith.ItemTechChildId', 'it.ItemTechId')
                        ->whereNotNull('ith.ItemTechParentId');
                })
                ->leftJoin($this->apiDbName . '.BrandProductMaster as bpm', function ($q) {
                    $q->on('bpm.ProductId', '=', 'p.NAME');
                })
                ->leftJoin($this->apiDbName . '.ItemTech as its', function ($q) use ($userClientLink) {
                    $q->on('its.BrandProductId', 'bpm.BrandProductId')
                        ->where('its.ClientId', $userClientLink->ClientId);
                })
                ->where(fn ($q) => $q->where('it.ClientId', $userClientLink->ClientId)->orWhere('it.ClientId', null))
                ->selectRaw('p.*,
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
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * fetch agent installed asset bios, proces
     */
    private function getNetworkDetails($req)
    {
        try {
            $sort=getSorting($req->Sort, 'DESCRIPTION', 'asc');
            $networks = DB::connection('mysql_ocs')
                    ->table($this->ocsDbName . '.networks')
                    ->where('HARDWARE_ID', $req->HardwareId)
                    ->orderBy($sort["Column"], $sort["Value"])
                    ->get();
            return [
                'networks' => $networks
            ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * created assets brand data
     */
    private function createdAssetProducts()
    {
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
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * created assets brand data
     */
    private function createdAssetBrands()
    {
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
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * created assets brand data
     */
    private function createdAssetDepartments()
    {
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
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * created assets brand data
     */
    private function createdAssetLocations()
    {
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
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * list network discovered assets with tag name
     */
    private function agentsAndAssets()
    {
        try {
            return DB::table($this->ocsDbName.'.accountinfo as ai')
                ->join($this->ocsDbName.'.tag_client_link as tcl', 'tcl.TAG', 'ai.TAG')
                ->join($this->ocsDbName
                    .'.bios as b', 'b.HARDWARE_ID', 'ai.HARDWARE_ID')
                ->join($this->ocsDbName.'.hardware as h', 'h.ID', 'ai.HARDWARE_ID')
                ->joinSub(function ($query) {
                        $query->select('ID', 'HARDWARE_ID', 'MACADDR', 'IPADDRESS',
                            DB::raw('
                                ROW_NUMBER() OVER (
                                    PARTITION BY HARDWARE_ID
                                ) AS rn'))
                    ->from($this->ocsDbName.'.networks')
                    ->where('STATUS', 'UP')
                    ->where('IPMASK', '<>', 'ffff:ffff:ffff:ffff::')
                    ->groupByRaw('1,2,3,4');
                }, 'n', function ($join) {
                    $join->on('n.HARDWARE_ID', '=', 'ai.HARDWARE_ID')
                            ->where('n.rn', 1);
                })
                ->leftJoin($this->ocsDbName
                    .'.netmap as nm', 'nm.HARDWARE_ID', 'ai.HARDWARE_ID')
                ->leftJoin($this->ocsDbName
                    .'.matched_assets as ma', 'ma.ENTITYID', 'n.MACADDR')
                ->leftJoin(config('database.connections.mysql.database')
                    .'.ItemTech as it', 'it.ItemTechId', 'ma.ITEMTECHID')
                ->selectRaw("n.MACADDR as Id,
                    ai.HARDWARE_ID as HardwareId,
                    ai.TAG as Tag,
                    h.USERID as ConnectedUser,
                    h.NAME as HostName,
                    h.WORKGROUP as WorkGroup,
                    h.OSNAME as OSName,
                    n.IPADDRESS as IPAddress,
                    n.MACADDR as MacAddress,
                    count(distinct nm.MAC) as IPDiscoveredAssets,
                    it.AssetId as AssetId,
                    b.SMODEL AS Model,
                    b.SSN as SerialNumber,
                    (select cpus.TYPE from ".$this->ocsDbName
                        .".cpus where (cpus.HARDWARE_ID = h.ID) limit 1) AS Processor,
                    (case when ((b.SMANUFACTURER is null) or (b.SMANUFACTURER = ''))
                        then ifnull((select MacAddresses.CompanyName from "
                        .$this->ocsDbName
                        .".MacAddresses where
                        ((MacAddresses.MacAddress like concat('%',substr(n.MACADDR,1,8),'%'))
                        or (MacAddresses.MacAddress like concat('%',substr(n.MACADDR,1,11),'%'))
                        or (MacAddresses.MacAddress like concat('%',substr(n.MACADDR,1,14),'%')))),
                        'Private') else b.SMANUFACTURER end) AS Brand,
                    500 as Capacity")
                ->where('tcl.CLIENTID', auth('api')->user()->userClientLink->ClientId)
                ->groupByRaw('1,2,3,4,5,6,7,8,9,11,12,13,15')->get()->groupBy('Tag');
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * list network discovered assets with tag name
     */
    private function IPDiscoveredAssets($request, $hardwareId)
    {
        try {
            return DB::table($this->ocsDbName.'.netmap as nm')
                ->leftJoin($this->ocsDbName
                    .'.matched_assets as ma', 'ma.ENTITYID', 'nm.MAC')
                ->leftJoin(config('database.connections.mysql.database')
                    .'.ItemTech as it', 'it.ItemTechId', 'ma.ITEMTECHID')
                ->when($request->SearchInput,
                    fn($q) => $q->where(fn($q) => $q
                            ->where('nm.TAG', 'like', "%{$request->SearchInput}%")
                            ->orWhere('nm.IP', 'like', "%{$request->SearchInput}%")
                            ->orWhere('nm.MAC', 'like', "%{$request->SearchInput}%")
                            ->orWhere('nm.MASK', 'like', "%{$request->SearchInput}%")
                            ->orWhere('it.AssetId', 'like', "%{$request->SearchInput}%")))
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
                        .$this->ocsDbName
                        .".MacAddresses where
                        ((MacAddresses.MacAddress like concat('%',substr(nm.MAC,1,8),'%'))
                        or (MacAddresses.MacAddress like concat('%',substr(nm.MAC,1,11),'%'))
                        or (MacAddresses.MacAddress like concat('%',substr(nm.MAC,1,14),'%')))),'Private') AS Brand")
                ->where('nm.HARDWARE_ID', $hardwareId)
                ->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function is used to handle the generation of alerts during the download or installation of the agent.
     * Additionally, it is used for the insertion of Tag names into a TagClientLink table.
     */
    public function generateAlertAndUpdateTag($details, $osType = null)
    {
        try {
            $token = $details->Token ?? null;
            $tagName = $details->Tag ?? null;
            $osType = $details->osType ? $details->osType : $osType;
            $assetDiscoveryToken = config('app.asset_discovery_token');

            // Check if the request is from an agent script and verify its auth token
            if ($token !== null && $token != $assetDiscoveryToken) {
                return false;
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
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * list network discovered assets with tag name
     */
    public function unMatchAssets($req)
    {
        try {
            $clientId = DB::table('User')
                            ->join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
                            ->where('Email', $req->Email)->value('ClientId');
            $itemIds = ItemTech::where('ClientId', $clientId)->pluck('ItemTechId')->toArray();
            return DB::table(config('database.connections.mysql_ocs.database').'.matched_assets')
                        ->whereIn('ITEMTECHID', $itemIds)->delete();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function is used to insert tags retrieved from the agent.
     */
    public function insertTagValue($request)
    {
        try {
            // Begin transaction
            DB::beginTransaction();

            // Fetching values from the request
            $clientId = $request->ClientId;
            $scriptVersion = $request->Version;
            $userId = $request->UserId;

            // Checking if ClientId and UserId are valid
            $isClientIdValid = DB::table('UserClientLink')
                ->where(['ClientId' => $clientId, 'UserId'=> $userId])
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
                        config('database.connections.mysql.database') . '.Company as c',
                        'c.ClientId',
                        '=',
                        'tcl.ClientId'
                    )
                    ->where('tcl.ID', $tagClientLinkId)
                    ->select('c.CompanyName', 'INCREMENT_ID')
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
            return "error";
        }
    }

    /**
     * fetch agent installed asset installed software details
     */
    private function fetchCVEDataReportingByComputer($req)
    {
        try {
            $sort=getSorting($req->Sort, 'CVSS', 'desc');
            return DB::table($this->ocsDbName.'.accountinfo as ai')
                ->join($this->ocsDbName.'.tag_client_link as tcl', 'tcl.TAG', 'ai.TAG')
                ->join($this->ocsInternalDbName
                    .'.cve_search_computer as cve', 'cve.HARDWARE_ID', 'ai.HARDWARE_ID')
                ->join($this->ocsDbName.'.hardware as h', 'h.ID', 'ai.HARDWARE_ID')
                ->join($this->ocsDbName.'.software_name as sn', 'sn.NAME', 'cve.SOFTWARE_NAME')
                ->join($this->ocsDbName.'.software_version as sv', 'sv.VERSION', 'cve.VERSION')
                ->join($this->ocsDbName.'.software as s', function($join) {
                    $join->on('s.NAME_ID', '=', 'sn.ID')
                        ->on('s.VERSION_ID', '=', 'sv.ID')
                        ->on('s.HARDWARE_ID', '=', 'cve.HARDWARE_ID');
                })
                ->leftJoin($this->ocsDbName.'.networks as n', function($q) {
                    $q->on('n.HARDWARE_ID', '=', 'cve.HARDWARE_ID')
                        ->on('n.IPADDRESS', '=', DB::raw('trim(SUBSTRING_INDEX(`h`.`IPADDR`, "/", 1))'));
                })
                ->leftJoin($this->ocsDbName
                    .'.matched_assets as ma', 'ma.ENTITYID', 'n.MACADDR')
                ->leftJoin($this->apiDbName.'.ItemTech as it', 'it.ItemTechId', 'ma.ITEMTECHID')
                ->when($req->SearchInput,
                    fn($q) => $q->where(fn($q) => $q
                            ->where('cve.HARDWARE_NAME', 'like', "%{$req->SearchInput}%")
                            ->orWhere('cve.VERSION', 'like', "%{$req->SearchInput}%")
                            ->orWhere('it.AssetId', 'like', "%{$req->SearchInput}%")))
                ->where('tcl.CLIENTID', auth('api')->user()->userClientLink->ClientId)
                ->where(DB::raw('CAST(cve.CVSS AS DECIMAL(10,2))'), '>', 6.9)
                ->joinSub(function ($query) {
                        $query->select('ID', 'HARDWARE_ID', 'SOFTWARE_NAME', 'VERSION', 'CVSS',
                        DB::raw('
                            ROW_NUMBER() OVER (
                                PARTITION BY HARDWARE_ID,
                                SOFTWARE_NAME,
                                VERSION ORDER BY CAST(CVSS AS DECIMAL(10,2)) DESC
                            ) AS rn'
                        ))
                    ->from($this->ocsInternalDbName.'.cve_search_computer')
                    ->orderBy('CVSS', 'DESC');

                }, 'ranked_cve', function ($join) {
                    $join->on('cve.SOFTWARE_NAME', '=', 'ranked_cve.SOFTWARE_NAME')
                        ->on('cve.VERSION', '=', 'ranked_cve.VERSION')
                        ->on('cve.ID', '=', 'ranked_cve.ID')
                        ->on('cve.HARDWARE_ID', '=', 'ranked_cve.HARDWARE_ID')
                        ->where('ranked_cve.rn', '=', 1);
                })
                ->selectRaw('cve.*, s.ID as SoftwareId, it.AssetId, it.ItemTechId')
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17')
                ->orderBy(
                    $sort["Column"] == 'CVSS' ? DB::raw('CAST(cve.CVSS AS DECIMAL(10,2))') : $sort["Column"],
                    $sort["Value"]
                )
                ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);

        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * fetch agent installed asset installed software details
     */
    private function fetchCVEDataReportingBySoftware($req)
    {
        try {
            $sort=getSorting($req->Sort, 'CVSS', 'desc');
            return DB::table($this->ocsDbName.'.accountinfo as ai')
                ->join($this->ocsDbName.'.tag_client_link as tcl', 'tcl.TAG', 'ai.TAG')
                ->join($this->ocsInternalDbName
                    .'.cve_search_computer as cve', 'cve.HARDWARE_ID', 'ai.HARDWARE_ID')
                ->join($this->ocsDbName.'.hardware as h', 'h.ID', 'ai.HARDWARE_ID')
                ->join($this->ocsDbName.'.software_name as sn', 'sn.NAME', 'cve.SOFTWARE_NAME')
                ->join($this->ocsDbName.'.software_version as sv', 'sv.VERSION', 'cve.VERSION')
                ->join($this->ocsDbName.'.software as s', function($join) {
                    $join->on('s.NAME_ID', '=', 'sn.ID')
                        ->on('s.VERSION_ID', '=', 'sv.ID')
                        ->on('s.HARDWARE_ID', '=', 'cve.HARDWARE_ID');
                })
                ->leftJoin($this->ocsDbName.'.matched_assets as ma', function($q) {
                    $q->on('ma.ENTITYID', '=', 's.ID')
                        ->where('ma.ENTITY', '=', 'Software');
                })
                ->leftJoin($this->apiDbName.'.ItemTech as it', 'it.ItemTechId', 'ma.ITEMTECHID')
                ->when($req->SearchInput,
                    fn($q) => $q->where(fn($q) => $q
                            ->where('cve.SOFTWARE_NAME', 'like', "%{$req->SearchInput}%")
                            ->orWhere('cve.VERSION', 'like', "%{$req->SearchInput}%")
                            ->orWhere('it.AssetId', 'like', "%{$req->SearchInput}%")))
                ->where('tcl.CLIENTID', auth('api')->user()->userClientLink->ClientId)
                ->joinSub(function ($query) {
                        $query->select('ID', 'HARDWARE_ID', 'SOFTWARE_NAME', 'VERSION','CVSS',
                            DB::raw('
                                ROW_NUMBER() OVER (
                                    PARTITION BY HARDWARE_ID,
                                    SOFTWARE_NAME,
                                    VERSION ORDER BY CAST(CVSS AS DECIMAL(10,2)) DESC
                                ) AS rn'))
                    ->from($this->ocsInternalDbName.'.cve_search_computer')
                    ->orderBy('CVSS', 'DESC');
                }, 'ranked_cve', function ($join) {
                    $join->on('cve.SOFTWARE_NAME', '=', 'ranked_cve.SOFTWARE_NAME')
                        ->on('cve.VERSION', '=', 'ranked_cve.VERSION')
                        ->on('cve.ID', '=', 'ranked_cve.ID')
                        ->on('cve.HARDWARE_ID', '=', 'ranked_cve.HARDWARE_ID')
                        ->where('ranked_cve.rn', '=', 1);
                })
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
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * fetch agent installed asset installed software details
     */
    private function fetchSoftwareCVEDataReporting($req)
    {
        try {
            $sort=getSorting($req->Sort, 'CVSS', 'desc');
            return DB::table($this->ocsDbName.'.software as s')
                ->join($this->ocsDbName.'.software_name as sn', 'sn.ID', 's.NAME_ID')
                ->join($this->ocsDbName.'.software_version as sv', 'sv.ID', 's.VERSION_ID')
                ->leftJoin($this->ocsInternalDbName.'.cve_search_computer as cve', function($join) {
                    $join->on('cve.SOFTWARE_NAME', '=', 'sn.NAME')
                        ->on('cve.VERSION', '=', 'sv.VERSION')
                        ->on('cve.HARDWARE_ID', '=', 's.HARDWARE_ID');
                })
                ->where('s.ID', $req->SoftwareId)
                ->joinSub(function ($query) {
                        $query->select('ID', 'HARDWARE_ID', 'SOFTWARE_NAME', 'VERSION','CVSS',
                            DB::raw('
                                ROW_NUMBER() OVER (
                                    PARTITION BY HARDWARE_ID, SOFTWARE_NAME, VERSION, CVSS ORDER BY CVSS DESC
                                ) AS rn'))
                    ->from($this->ocsInternalDbName.'.cve_search_computer')
                    ->orderBy('CVSS', 'DESC');
                }, 'ranked_cve', function ($join) {
                    $join->on('cve.SOFTWARE_NAME', '=', 'ranked_cve.SOFTWARE_NAME')
                        ->on('cve.VERSION', '=', 'ranked_cve.VERSION')
                        ->on('cve.ID', '=', 'ranked_cve.ID')
                        ->on('cve.HARDWARE_ID', '=', 'ranked_cve.HARDWARE_ID')
                        ->where('ranked_cve.rn', '=', 1);
                })
                ->selectRaw('cve.*, s.ID as SoftwareId')
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15')
                ->orderBy(
                    $sort["Column"] == 'CVSS' ? DB::raw('CAST(cve.CVSS AS DECIMAL(10,2))') : $sort["Column"],
                    $sort["Value"]
                )
                ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);

        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * fetch auto created assets
     */
    private function getAutoCreatedAssets($req)
    {
        try {
            $sort=getSorting($req->Sort, 'Tag', 'asc');
            $user = auth('api')->user();
            $userClient = $user->userClientLink;
            return DB::connection()->query()->fromSub(function ($query) use($userClient) {
                $query->from('v_ItemTech as vit')
                ->join('ItemTechLog as itl', function($join) {
                    $join->on('itl.ItemTechId', '=', 'vit.ItemTechId')
                    ->where('itl.Comment', __('message.asset_from_aad', ['name' => 'created']))
                    ->where('AreaChanged', 'Created At');
                })
                ->join('BrandProductMaster as bpm', 'bpm.BrandProductId', '=', 'vit.BrandProductId')
                ->joinSub(function ($query) {
                        $query->select('HARDWARE_ID', 'ITEMTECHID',
                            DB::raw('
                                ROW_NUMBER() OVER (
                                    PARTITION BY ITEMTECHID
                                ) AS rn'))
                    ->from($this->ocsDbName.'.matched_assets');
                }, 'ma', function ($join) {
                    $join->on('ma.ITEMTECHID', '=', 'vit.ItemTechId')
                        ->where('ma.rn', '=', 1);
                })
                ->join($this->ocsDbName.'.accountinfo as ai', 'ai.HARDWARE_ID', '=', 'ma.HARDWARE_ID')
                ->where('vit.ClientId', $userClient->ClientId)
                ->where('vit.ItemTechStatus', ItemTech::ACTIVE)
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
                ', ['Computer/Host Name','Serial Number' , 'Mac Address', 'Product Version']);
                }, 'it')
                ->when($req->SearchInput,
                    fn($q) => $q->where(fn($q) => $q->where('Tag', 'like', "%{$req->SearchInput}%")
                            ->orWhere('AssetId', 'like', "%{$req->SearchInput}%")
                            ->orWhere('ProductId', 'like', "%{$req->SearchInput}%")
                            ->orWhere('SerialNumber', 'like', "%{$req->SearchInput}%")
                            ->orWhere('HostName', 'like', "%{$req->SearchInput}%")
                            ->orWhere('MacAddress', 'like', "%{$req->SearchInput}%")
                            ->orWhere('ProductVersion', 'like', "%{$req->SearchInput}%")
                            ->orWhere('Brand', 'like', "%{$req->SearchInput}%")))
                ->orderBy($sort['Column'], $sort['Value'])
                ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);

        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Fetches details of discovered assets, including IP addresses discovered and SNMP.
     *
     */
    private function fetchDiscoveredAssetsListing($request)
    {
        try {
            $discoveredAssetsView = $this->ocsInternalDbName . '.v_discovered_assets';
            $hardwareId = $request->HardwareId;

            $sort = getSorting($request->Sort, 'DiscoveredAssetId', 'desc');

            $data = DB::table($discoveredAssetsView)
                ->where("HARDWARE_ID", $hardwareId)
                ->when(isset($request->SearchInput) && $request->SearchInput !== '',  function ($q) use ($request) {
                    $q->where(
                        fn ($q) => $q->where('Brand', 'like', "%{$request->SearchInput}%")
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
            \Log::error($e->getMessage());
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Fetches details of particular discovered asset.
     *
     */
    private function getDiscoveredAssetDetails($request)
    {
        try {
            $snmpTable = $this->ocsInternalDbName . '.snmp_data as snmp';
            $ipDiscoveryTable = $this->ocsInternalDbName . '.ip_discovery as ip';

            return DB::table($ipDiscoveryTable)
                ->leftJoin($snmpTable, 'snmp.DefaultMac', '=', 'ip.MAC')
                ->leftJoin($this->ocsDbName . '.matched_assets as ma', 'ma.MACADDR', '=', 'ip.MAC')
                ->leftJoin($this->apiDbName . '.ItemTech as it', 'it.ItemTechId', '=', 'ma.ITEMTECHID')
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
            \Log::error($e->getMessage());
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
}
