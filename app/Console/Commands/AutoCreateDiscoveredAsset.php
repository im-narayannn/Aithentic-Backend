<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Technology\ItemTech;
use App\Models\Technology\ItemTechAttributes;
use App\Models\Technology\ItemTechHierarchy;
use App\Models\Technology\TechGroupTechTypeLink;
use App\Models\Technology\TechGroupTypeTechAttrbuteLink;
use App\Models\Technology\TechTypeTechAttributeLink;
use App\Services\v8\Technology;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class AutoCreateDiscoveredAsset extends Command
{
    /**
     * Product Version
     */
    protected $productVersionId = 15;

    /**
     * Mac Address
     */
    protected $macAddressId = 14;

    /**
     * Host Name
     */
    protected $hostId = 24;

    /**
     * Serial Number
     */
    protected $serialId = 21;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:auto-create-discovered-asset';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create discovered asset automatically.';

    protected $aadUserId;

    public function __construct()
    {
        parent::__construct();
        $details = getAutomationUserDetails();
        if ($details && property_exists($details, 'UserId')) {
            $this->aadUserId = $details->UserId;
        }
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        // algo
        // match hardware_id if mac address found in ItemTech table or
        // match hardware_id if hardware SMODEL, SMANUFACTURER bios column with ItemTech table Brand,Product column
        // add hardware_id if hardware SMODEL, SMANUFACTURER bios column with BrandProductMaster
        // then find assets that have been created or matched from matched_assets table
        // then using hardware_id from matched_assets find softwares
        // then each software searched in ItemTech table whether it is created
        // if created then link it to matched_assets ItemTechId if version is same
        // if not found then search BrandProductMaster with exact or close match,
        // if found create new asset and link it to matched_assets ItemTechId with discovered version
        // if new version discovered then unlink previous one and link new one
        try {
            $addedAssets = DB::connection('mysql_ocs')
                ->table(MATCHED_ASSEST_ALIAS)
                ->join(ACCOUNT_INFO_AS_AI, 'ai.HARDWARE_ID', 'ma.HARDWARE_ID')
                ->pluck('DEVICENAME')->toArray();
            $unaddedHardwares = DB::connection('mysql_ocs')
                ->table('hardware as h')
                ->join(ACCOUNT_INFO_AS_AI, 'ai.HARDWARE_ID', 'h.ID')
                ->join('networks as ne', 'ne.HARDWARE_ID', 'h.ID')
                ->leftJoin(ACCOUNT_INFO_AS_AI, 'ma.ENTITYID', 'ne.MACADDR')
                ->join('bios as b', 'b.HARDWARE_ID', 'h.ID')
                ->whereNotIn('NAME', $addedAssets)
                ->whereNull('ma.MACADDR')
                ->where('ne.STATUS', 'Up')
                ->selectRaw('
                    ai.TAG,
                    b.HARDWARE_ID,
                    ne.MACADDR,
                    b.SMODEL,
                    b.SMANUFACTURER,
                    b.SSN,
                    h.UUID,
                    h.NAME,
                    h.PROCESSORT,
                    h.DEVICEID,
                    ne.ID
                ')->orderBy('ne.ID', 'asc');

            $unaddedHardwares = DB::connection('mysql_ocs')
                                ->table($unaddedHardwares)
                                ->selectRaw('
                                    TAG,
                                    HARDWARE_ID,
                                    group_concat(MACADDR) as MACADDR,
                                    SMODEL,
                                    SMANUFACTURER,
                                    SSN,
                                    UUID,
                                    NAME,
                                    PROCESSORT,
                                    DEVICEID
                                ')->groupByRaw('1,2,4,5,6,7,8,9,10')->get();

            $addedHardwares = DB::connection('mysql_ocs')
                                ->table('hardware as h')
                                ->join(ACCOUNTINFO_ALIAS, 'ai.HARDWARE_ID', 'h.ID')
                                ->join('networks as ne', 'ne.HARDWARE_ID', 'h.ID')
                                ->join(MATCHED_ASSEST_ALIAS, 'ma.ENTITYID', 'ne.MACADDR')
                                ->join('bios as b', 'b.HARDWARE_ID', 'h.ID')
                                ->whereIn('NAME', $addedAssets)
                                ->where('ne.STATUS', 'Up')
                                ->distinct()
                                ->selectRaw('
                                    ai.TAG,
                                    b.HARDWARE_ID,
                                    ne.MACADDR,
                                    b.SMODEL,
                                    b.SMANUFACTURER,
                                    b.SSN,
                                    h.UUID,
                                    h.NAME,
                                    ma.ITEMTECHID,
                                    h.PROCESSORT,
                                    h.DEVICEID
                                ')
                                ->get();

                                $createdHardwareAssets = DB::table('ItemTech as it')
                                ->join('ItemTechAttributes as ita', 'ita.ItemTechId', 'it.ItemTechId')
                                ->leftJoin(
                                    config('database.connections.mysql_ocs.database') . '.matched_assets as ma',
                                    'ma.ItemTechId',
                                    'it.ItemTechId'
                                )
                                ->join('TechAttributes as ta', 'ta.TechAttributesId', 'ita.AttributeId')
                                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', 'it.BrandProductId')
                                ->join(BRAND_ALIAS, 'b.BrandId', 'bpm.BrandId')
                                ->where('it.TechTypesId', ItemTech::HARDWARE)
                                // to match asset Mac Address column
                                ->whereIn('ta.AttributeName', [MACADDRESS, HOSTNAME])
                                // filtering it so that same asset should not be matched again
                                ->whereNull('ma.ItemTechId')
                                ->whereNotIn('ItemTechStatus', [ItemTech::DELETED])
                                ->selectRaw('
                                    it.ItemTechId as ItemTechId,
                                    (CASE WHEN ma.ItemTechId is NULL THEN false ELSE true END) as HardwareMatched,
                                    b.BrandName as BrandName,
                                    bpm.ProductId as ProductId,
                                    group_concat(ita.TechAttributeValue) as TechAttributeValue,
                                    it.ClientId,
                                    it.TechTypesId,
                                    it.TechGroupId
                                ')
                                ->groupbyRaw('1,2,3,4,6,7,8')->get();
            $this->addNewHardware($unaddedHardwares, $createdHardwareAssets);
            $this->newSoftwaresForAddedHardware($addedHardwares);
        } catch (\Exception $e) {
            dd([$e->getMessage(), $e->getLine()]);
        }
    }

    private function addNewHardware($unaddedHardwares, $createdHardwareAssets) #NOSONAR
    {
        try {
            foreach ($unaddedHardwares as $unaddedHardware) {
                $assetCreated = false;
                $assetMatched = false;
                $tagArray = explode('-', $unaddedHardware->TAG);
                // valid tag
                // some tags get inserted as NA which breaks the script
                // added check for that
                if (count($tagArray) > 1) {
                    $clientLink = (array)DB::table('UserClientLink')->where('ClientId', $tagArray[1])->first();
                    if ($clientLink) {
                        $user = (array)DB::table('User')->where('UserId', $clientLink['UserId'])->first();
                        $clientHardwareAssets = $createdHardwareAssets->where('ClientId', $tagArray[1])->all();
                        $defaults = DB::table('ClientDefaultBehaviour')->where('ClientId', $tagArray[1])->first();
                        $defaultAssigneeId = $defaults->ItemAssignedId;
                        if ($defaults && $defaults->AutomaticDiscoveredAssets) {
                            foreach ($clientHardwareAssets as $asset) {
                                // asset created then break
                                if ($assetCreated) {
                                    break;
                                }

                                // check if any of the existing asset has same
                                // Mac address or Manufacturer & model
                                // then consider it exact match
                                $macAddresses = explode(',', $unaddedHardware->MACADDR);
                                $attributes = explode(',', $asset->TechAttributeValue);
                                $existedMacAddr = array_values(array_filter(
                                    $macAddresses,
                                    fn($mac) => in_array(strtolower($mac), array_map('strtolower', $attributes))
                                ));
                                $existedMacAddr = count($existedMacAddr) ?
                                                $existedMacAddr[0] :
                                                $macAddresses[0];
                                if (
                                    array_intersect($attributes, $macAddresses)
                                    || in_array($unaddedHardware->NAME, $attributes)
                                ) {
                                    $assetMatched = true;
                                    $this->matchAsset([
                                        $existedMacAddr,
                                        'Hardware',
                                        $asset->ItemTechId,
                                        $unaddedHardware->HARDWARE_ID,
                                        $unaddedHardware->UUID,
                                        $existedMacAddr,
                                        $unaddedHardware->NAME,
                                        'Matched',
                                        $tagArray[1],
                                        [
                                            MACADDRESS => $this->macAddressId.'$$^^'.$existedMacAddr,
                                            HOSTNAME => $this->hostId.'$$^^'.$unaddedHardware->NAME,
                                            'Serial Number' => $this->serialId.'$$^^'.$unaddedHardware->SSN,
                                        ],
                                        $asset->TechTypesId,
                                        $asset->TechGroupId
                                    ]);
                                    $matchedItem = DB::table('ItemTech')
                                                        ->where('ItemTechId', $asset->ItemTechId)
                                                        ->first();
                                    Technology::insertInLog(
                                        $asset->ItemTechId,
                                        'Asset Matched',
                                        $matchedItem->LifeCycleStatusId,
                                        __('message.asset_from_aad', ['name' => 'matched']),
                                        $this->aadUserId,
                                        $matchedItem->UpdatedAt,
                                        '',
                                        '',
                                        $defaultAssigneeId,
                                        null,
                                        1
                                    );
                                }

                                // current OCS discovered hardware matched
                                // with created Itemtech
                                if ($assetMatched) {
                                    $this->createMatchDiscoveredSoftware(
                                        $tagArray,
                                        $unaddedHardware,
                                        $asset,
                                        $defaults,
                                        $clientLink,
                                        $user
                                    );
                                    break;
                                }
                            }
                            // no created asset matched with discovered asset
                            // then create new asset
                            if (!$assetMatched) {
                                $assetCreated = true;
                                $createNewHardware = $this->createDiscoveredAsset([
                                    $unaddedHardware->SMODEL,
                                    $unaddedHardware->SMANUFACTURER,
                                    $tagArray,
                                    [1],
                                    $defaults,
                                    $clientLink,
                                    $user,
                                    'Hardware',
                                    $existedMacAddr,
                                    $unaddedHardware->HARDWARE_ID,
                                    $unaddedHardware->UUID,
                                    [
                                        MACADDRESS => $this->macAddressId.'$$^^'.$existedMacAddr,
                                        HOSTNAME => $this->hostId.'$$^^'.$unaddedHardware->NAME,
                                        'Serial Number' => $this->serialId.'$$^^'.$unaddedHardware->SSN,
                                    ],
                                    $unaddedHardware->PROCESSORT.' '.$unaddedHardware->DEVICEID,
                                    $unaddedHardware->NAME
                                ]);

                                if ($createNewHardware) {
                                    $this->createMatchDiscoveredSoftware(
                                        $tagArray,
                                        $unaddedHardware,
                                        (object)$createNewHardware,
                                        $defaults,
                                        $clientLink,
                                        $user
                                    );
                                }
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            dd([$e->getMessage(), $e->getLine()]);
        }
    }

    private function newSoftwaresForAddedHardware($addedHardwares)
    {
        try {
            foreach ($addedHardwares as $addedHardware) {
                $tagArray = explode('-', $addedHardware->TAG);
                // valid tag
                // some tags get inserted as NA which breaks the script
                // added check for that
                if (count($tagArray) > 1) {
                    $clientLink = (array)DB::table('UserClientLink')->where('ClientId', $tagArray[1])->first();
                    $user = (array)DB::table('User')->where('UserId', $clientLink['UserId'])->first();
                    $defaults = DB::table('ClientDefaultBehaviour')->where('ClientId', $tagArray[1])->first();
                    $asset = DB::table('ItemTech')->where('ItemTechId', $addedHardware->ITEMTECHID)->first();
                    if ($defaults && $defaults->AutomaticDiscoveredAssets) {
                        // current OCS discovered hardware matched
                        // with created Itemtech
                        $this->createMatchDiscoveredSoftware(
                            $tagArray,
                            $addedHardware,
                            $asset,
                            $defaults,
                            $clientLink,
                            $user
                        );
                    }
                }
            }
        } catch (\Exception $e) {
            dd([$e->getMessage(), $e->getLine()]);
        }
    }
    private function createMatchDiscoveredSoftware( #NOSONAR
        $tagArray,
        $unaddedHardware,
        $asset,
        $defaults,
        $clientLink,
        $user
    ) {
        try {
            $createdSoftwares = DB::table('ItemTech as it')
                ->join('ItemTechAttributes as ita', 'ita.ItemTechId', 'it.ItemTechId')
                ->leftJoin(
                    config('database.connections.mysql_ocs.database') . '.matched_assets as ma',
                    'ma.ItemTechId',
                    'it.ItemTechId'
                )->join('TechAttributes as ta', 'ta.TechAttributesId', 'ita.AttributeId')
                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', 'it.BrandProductId')
                ->join(BRAND_ALIAS, 'b.BrandId', 'bpm.BrandId')
                ->where('it.ClientId', $tagArray[1])
                ->where(
                    fn ($q) => $q->where('it.TechTypesId', 6)
                        ->orWhere('it.TechTypesId', 2)
                )->where('ta.AttributeName', 'Product Version') // to match asset Mac Address column
                ->whereNotIn('ItemTechStatus', [ItemTech::DELETED])
                ->distinct()
                ->select('ProductId', 'BrandName', 'TechAttributeValue', 'it.ItemTechId')
                ->get();
            DB::connection('mysql_ocs')
                ->table('software as s')
                ->join('software_version as sv', 'sv.ID', '=', 's.VERSION_ID')
                ->join('software_name as sn', 'sn.ID', '=', 's.NAME_ID')
                ->join('software_publisher as sp', 'sp.ID', '=', 's.PUBLISHER_ID')
                ->where('s.HARDWARE_ID', $unaddedHardware->HARDWARE_ID)
                ->distinct()
                ->selectRaw('s.HARDWARE_ID, s.ID, sv.VERSION, sn.NAME, sp.PUBLISHER, s.COMMENTS')
                ->orderBy('ID')->chunk(50, function ($softwares) use (
                    $tagArray,
                    $createdSoftwares,
                    $asset,
                    $defaults,
                    $clientLink,
                    $user,
                    $unaddedHardware,
                ) {
                    foreach ($softwares as $software) {
                        $request = new Request;
                        $softwaresCreated = [];
                        $cleanedName = Http::get('https://optimus-qa.aithentic.com/v0/software/name/clean?software_name='.$software->NAME);
                        $filterSoftwares = $createdSoftwares->filter(function($item) use ($software){
                            return strtolower($item->ProductId) == strtolower($software->NAME);
                        });

                        $softwaresWithSameVersion = $filterSoftwares
                            ->where('TechAttributeValue', $software->VERSION)
                            ->pluck('ItemTechId')->toArray();

                        $softwaresCreated = array_merge($softwaresCreated, $softwaresWithSameVersion);
                        $softwaresCount = count($softwaresWithSameVersion);
                        if (!$softwaresCount) {
                            $discoveredAsset = $this->createDiscoveredAsset([
                                $cleanedName->json()['cleaned_name'],
                                $software->PUBLISHER,
                                $tagArray,
                                [2, 6],
                                $defaults,
                                $clientLink,
                                $user,
                                'Software',
                                $software->ID,
                                $unaddedHardware->HARDWARE_ID,
                                null,
                                ['Product Version' => $this->productVersionId.'$$^^'.$software->VERSION],
                                $software->COMMENTS,
                                $cleanedName->json()['cleaned_name']
                            ]);

                            if ($discoveredAsset) {
                                DB::table('ItemTechHierarchy')->insert([
                                    'ClientId' => $tagArray[1],
                                    'ItemTechChildId' => $discoveredAsset['ItemTechId'],
                                    'ItemTechParentId' => $asset->ItemTechId,
                                    'CreatedAt' => now('UTC'),
                                    'UpdatedAt' => now('UTC')
                                ]);
                                array_push($softwaresCreated, $discoveredAsset['ItemTechId']);
                            }
                        }

                        $softwaresWithoutSameVersion = $filterSoftwares
                            ->where('TechAttributeValue', '<>', $software->VERSION)
                            ->pluck('ItemTechId')->toArray();

                        if ($asset) {
                            // check if software is already linked or not
                            $softwaresToBeLinked = ItemTechHierarchy::where('ItemTechParentId', $asset->ItemTechId)
                                ->whereNotNull('ItemTechChildId')
                                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                                ->whereIn('ItemTechChildId', $softwaresCreated)
                                ->get()
                                ->pluck('ItemTechChildId')->toArray();

                            $softwaresToBeLinked = array_diff($softwaresWithSameVersion, $softwaresToBeLinked);

                            $childAssets = ItemTechHierarchy::where('ItemTechParentId', $asset->ItemTechId)
                                ->whereNotNull('ItemTechChildId')
                                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                                ->whereIn('ItemTechChildId', $softwaresWithoutSameVersion)
                                ->get()
                                ->pluck('ItemTechChildId')->toArray();

                            foreach ($softwaresWithoutSameVersion as $softwareWithoutSameVersion) {
                                if (in_array($softwareWithoutSameVersion, $childAssets)) {
                                    $request->replace([
                                        'ItemTechId' => $asset->ItemTechId,
                                        'ChildId' => $softwareWithoutSameVersion,
                                        'AssetDiscoverySoftwareFromCommand' => true,
                                        'ClientId' => $tagArray[1]
                                    ]);
                                    $delinkSoftware = (new Technology)->delinkTech($request);
                                    if ($delinkSoftware) {
                                        $delinkItem = ItemTech::find($asset->ItemTechId);
                                        Technology::insertInLog(
                                            $asset->ItemTechId,
                                            'Component Removed',
                                            $delinkItem->LifeCycleStatusId,
                                            __('message.asset_from_aad', ['name' => 'delinked']),
                                            $this->aadUserId,
                                            $delinkItem->UpdatedAt,
                                            '',
                                            '',
                                            $delinkItem->ItemAssignedId,
                                            null,
                                            1
                                        );
                                        Technology::insertInLog(
                                            $softwareWithoutSameVersion,
                                            'Parent Removed',
                                            $delinkItem->LifeCycleStatusId,
                                            __('message.asset_from_aad', ['name' => 'delinked']),
                                            $this->aadUserId,
                                            $delinkItem->UpdatedAt,
                                            '',
                                            '',
                                            $delinkItem->ItemAssignedId,
                                            null,
                                            1
                                        );
                                    }
                                    DB::table(config('database.connections.mysql_ocs.database') . '.matched_assets')
                                        ->where('HARDWARE_ID', $unaddedHardware->HARDWARE_ID)
                                        ->where('ITEMTECHID', $softwareWithoutSameVersion)
                                        ->update(['Status' => ItemTech::DELETED]);
                                }
                            }

                            if (count($softwaresToBeLinked) > 0) {
                                foreach ($softwaresToBeLinked as $matchSoftware) {
                                    $this->matchAsset([
                                        $software->ID,
                                        'Software',
                                        $matchSoftware,
                                        $unaddedHardware->HARDWARE_ID,
                                        '',
                                        $unaddedHardware->MACADDR,
                                        $cleanedName->json()['cleaned_name'],
                                        'Matched',
                                        $tagArray[1]
                                    ]);
                                    array_push($softwaresCreated, $matchSoftware);
                                }
                                $request->replace([
                                    'ItemTechId' => $asset->ItemTechId,
                                    'ChildId' => $softwaresToBeLinked,
                                    'AssetDiscoverySoftwareFromCommand' => true,
                                    'UserId' => $user['UserId'],
                                    'ClientId' => $tagArray[1],
                                    'aadUserId' => $this->aadUserId,
                                ]);
                                (new Technology)->linkTech($request);
                            }
                        }
                    }
                });
        } catch (\Exception $e) {
            dd([$e->getMessage(), $e->getLine()]);
        }
    }

    private function createDiscoveredAsset($req) #NOSONAR
    {
        try {
         // Assign arguments to specific variables
         $model = $req[0];
         $manufacturer = $req[1];
         $tagArray = $req[2];
         $techTypesId = $req[3];
         $defaults = $req[4];
         $clientLink = $req[5];
         $user = $req[6];
         $entity = $req[7];
         $entityId = $req[8];
         $hardwareId = $req[9];
         $uuid = $req[10];
         $attributes = $req[11];
         $description = $req[12];
         $name = $req[13];
            if ($defaults && $defaults->MostLikelyProduct) {
                $data = [
                    [
                        "Id" => "1",
                        "ProductDescription" => $description,
                        "BrandName" => $manufacturer,
                        "ProductId" => $model,
                        "Ram" => "",
                        "Harddrive" => "",
                        "Processor" => ""
                    ]
                ];

                $response = Http::post(config('app.lima_url').'?page=1&size=3', [
                    'json' => $data
                ]);

                if ($response->successful()) {
                    $responseData = $response->json();
                    $maxMatched = -1;
                    $products = [];
                    foreach ($responseData->items as $item) {
                        if (
                            $item->MatchConfidence &&
                            $item->MatchConfidence > $maxMatched &&
                            $item->Message != __('message.lima_product_not_found')
                        ) {
                            $products = $item->ProductId;
                        }
                    }
                    $product = DB::table(BRAND_PRODUCT_MASTER_ALIAS)
                        ->join(BRAND_ALIAS, 'b.BrandId', 'bpm.BrandId')
                        ->where(fn($q) => $q->where('bpm.ClientId', $tagArray[1])
                                            ->orWhere('bpm.ClientId', ADMIN_CLIENT_ID))
                        ->whereIn('ProductId', $products)
                        ->first();
                }
            }

            if (($defaults && !$defaults->MostLikelyProduct) || !isset($product)) {
                $product = DB::table(BRAND_PRODUCT_MASTER_ALIAS)
                    ->join(BRAND_ALIAS, 'b.BrandId', 'bpm.BrandId')
                    ->where(fn($q) => $q->where('bpm.ClientId', $tagArray[1])
                                        ->orWhere('bpm.ClientId', ADMIN_CLIENT_ID))
                    ->where('ProductId', $model)
                    ->whereIn('TechTypesId', $techTypesId)
                    ->first();
            }
            $request = new Request();
            $countTech = DB::table('ItemTech')->where('ClientId', $tagArray[1])->count();
            $assetConfig = DB::table('Client')->where('ClientId', $tagArray[1])->first()->AssetIdConfig;
            $clientLink['subscription'] = DB::table('Subscription')
                                                ->where('ClientId', $clientLink['ClientId'])
                                                ->where('SubscriptionStatus', ACTIVE)->first();
            $clientLink['userClient'] = DB::table('Client')
                                                ->where('ClientId', $clientLink['ClientId'])
                                                ->where('ClientStatus', ACTIVE)->first();

            if ($product) {
                $lifeCycleStatus = DB::table('LifeCycleStatus')
                    ->where('TechTypesId', $product->TechTypesId)
                    ->where('LifeCycleStatus', ACTIVE)->first();
                $request->replace([
                    'BrandProductId' => $product->BrandProductId,
                    'TechTypesId' => $product->TechTypesId,
                    'TechGroupId' => $product->TechGroupId,
                    'BrandId' => $product->BrandId,
                    'AddressBookId' => $defaults->AddressBookId,
                    'DepartmentId' => $defaults->DepartmentId,
                    'UserId' => $user['UserId'],
                    'AssetId' => $tagArray[1] . '-' . ($countTech + 2),
                    'LifeCycleStatusId' => $lifeCycleStatus->LifeCycleStatusId,
                    'Type' => 'Save',
                    'ItemTechDocLink' => [],
                    'ClientId' => $tagArray[1],
                    'BudgetCurrencyID' => 1,
                    'ItemAssignedId' => $defaults->ItemAssignedId,
                    'ActualPaymentCurrencyID' => 1,
                    'Comment' => __('message.asset_from_aad', ['name' => 'created']),
                    'AssetDiscoverySoftwareFromCommand' => true,
                    'User' => $user,
                    'UserClientLink' => $clientLink,
                    'AssetConfig' => $assetConfig,
                    'aadUserId' => $this->aadUserId,
                    'HardwareId' => $hardwareId,
                    'Id' => $entityId
                ]);
                try {
                    $tech = Technology::createItemTech($request);

                    if ($tech) {
                        $this->createAttributes(
                            $product->TechTypesId,
                            $product->TechGroupId,
                            $tech['ItemTechId'],
                            $attributes
                        );
                        if (isset($attributes[MACADDRESS])) {
                            if (count(explode('$$^^', $attributes[MACADDRESS])) > 1) {
                                $mac = explode('$$^^', $attributes[MACADDRESS])[1];
                            } else {
                                $mac = $attributes[MACADDRESS];
                            }
                        } else {
                            $mac = null;
                        }
                        $this->matchAsset([
                            $entityId,
                            $entity,
                            $tech['ItemTechId'],
                            $hardwareId,
                            $uuid,
                            $mac,
                            $name,
                            'Created',
                            $tagArray[1]
                        ]);
                    }
                    return $tech;
                } catch (\Exception $e) {
                    if ($e->getMessage() == __('message.assets_limit_exceeded')) {
                        return null;
                    }
                    dd([$e->getMessage(), $e->getLine()]);
                }
            }
        } catch (\Exception $e) {
            dd([$e->getMessage(), $e->getLine()]);
        }
    }

    private function matchAsset($req)
    {
        try {
            // Assign arguments to specific variables
            $entityId = $req[0];
            $entity = $req[1];
            $itemTechId = $req[2];
            $hardwareId = $req[3];
            $uuid = $req[4];
            $macAddr = $req[5];
            $deviceName = $req[6];
            $matchedOrCreated = $req[7];
            $clientId = $req[8];
            $attributes = isset($req[9]) ? $req[9] : [];
            $techTypesId = isset($req[10]) ? $req[10] : null;
            $techGroupId = isset($req[11]) ? $req[11] : null;
            if ($entity || $deviceName != '') {
                DB::table(config('database.connections.mysql_ocs.database') . '.matched_assets')
                    ->insert([
                        'ENTITYID' => $entityId,
                        'ENTITY' => $entity,
                        'ITEMTECHID' => $itemTechId,
                        'HARDWARE_ID' => $hardwareId,
                        'UUID' => $uuid,
                        'ClientId' => $clientId,
                        'MACADDR' => $macAddr,
                        'DEVICENAME' => $deviceName,
                        'MATCH_TYPE' => $matchedOrCreated
                    ]);
                }
            if (count($attributes)) {
                $this->createAttributes($techTypesId, $techGroupId, $itemTechId, $attributes);
            }
        } catch (\Exception $e) {
            dd([$e->getMessage(), $e->getLine()]);
        }
    }

    private function createAttributes($techTypesId, $techGroupId, $itemTechId, $assetAttributes)
    {
        try {
            $assetAttributes = array_values($assetAttributes);
            // global data associated
            // with tech type only
            $techAttributes = TechTypeTechAttributeLink::with('techAttribute')
                ->where(['TechTypesId' => $techTypesId])
                ->whereHas('techAttribute', fn ($q) => $q->where('TechAttributesStatus', 'Active'))
                ->pluck('TechAttributeId')->toArray();

            if ($techTypesId == ItemTech::HARDWARE) {
                array_push($techAttributes, $this->macAddressId);
                array_push($techAttributes, $this->hostId);
                array_push($techAttributes, $this->serialId);
                $techAttributes = array_unique($techAttributes);
            }

            // global data associated
            // with tech group and tech type
            $techGroupLinkId = TechGroupTechTypeLink::where([
                'TechGroupId' => $techGroupId,
                'TechTypesId' => $techTypesId
            ])->first();
            if ($techGroupLinkId) {
                $groupAndTypeLinkedAttributes = TechGroupTypeTechAttrbuteLink::with('techAttribute')
                    ->where(['TechGroupTypeId' => $techGroupLinkId->TechGroup_TechType_LinkId, 'Status' => 'Active'])
                    ->whereHas('techAttribute', fn ($q) => $q->where('TechAttributesStatus', 'Active'))
                    ->pluck('TechAttributeId')->toArray();
            }
            $attributes = array_merge(
                $techAttributes,
                isset($groupAndTypeLinkedAttributes)
                ? $groupAndTypeLinkedAttributes
                : []
            );

            $createdAttr = ItemTechAttributes::where('ItemTechId', $itemTechId)
                            ->pluck('AttributeId')->toArray();

            // filter only those that are not created earlier
            // this is used while match asset
            $attributes = array_unique(array_diff($attributes, $createdAttr));

            $newAttributes = [];
            $attribueKeys = [];
            foreach ($attributes as $attribute) {
                $attributePresent = false;
                foreach ($assetAttributes as $assetAttribute) {
                    $assetAttribute = explode('$$^^', $assetAttribute);
                    if ($assetAttribute[0] == $attribute) {
                        $attributePresent =  true;
                        $newAttributes['DYNA_'.$attribute] = $assetAttribute[1];
                        array_push($attribueKeys, 'DYNA_'.$attribute);
                    }
                }

                if (!$attributePresent) {
                    array_push($attribueKeys, 'DYNA_'.$attribute);
                    $newAttributes['DYNA_'.$attribute] = '';
                }
            }
            $newAttributes['Type'] = 'Save';
            $newAttributes['ItemTechId'] = $itemTechId;

            Technology::createItemtechAttributes($attribueKeys, $newAttributes, $itemTechId);
        } catch (\Exception $e) {
            dd([$e->getMessage(), $e->getLine()]);
        }
    }
}
