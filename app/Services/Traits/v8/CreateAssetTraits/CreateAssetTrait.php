<?php

namespace App\Services\Traits\v8\CreateAssetTraits;

use App\Jobs\v8\ProcessItemTech;
use App\Models\User\UserClientLink as UserClientLinkModel;
use Illuminate\Support\Facades\DB;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTechAttributes;
use App\Models\User\User;
use App\Models\Technology\ItemTech;
use App\Models\Clients\Client;
use App\Models\Technology\TechAttributes;
use App\Models\Address\AddressBook;
use App\Models\Company\CompanyBrand;
use App\Models\Contract\Contract;
use App\Models\Contract\ContractItemTech;
use App\Models\Alerts\Alert;
use Illuminate\Support\Facades\Log;
use Illuminate\Database\QueryException;

/**
 * @SuppressWarnings("php:S112")
 */
trait CreateAssetTrait
{
    use ProcessAssetCreationJobTrait;

    /**
     * max retries
     */
    private static $maxRetries = 50;
    private static $assetId = '';

    /**
     * add technology
     * insert data in itemtech table
     */
    public static function createOrUpdateItemTech($req, $isBulkEdit, $isBulkUpload) //NOSONAR
    {
        try {
            $userClientDetails = self::getUserClientDetails($req);
            $assetsInfo = self::getTechCount($req, $userClientDetails['User']);
            Log::channel('bulk-upload-tech')->debug('Total asset count and created asset count', [
                'Object' => $assetsInfo,
                'Timestamp' => now('UTC')
            ]);
            if (($assetsInfo['TechnologyCount'] == $assetsInfo['MaxAssets']) && ($req->Type !== UPDATE)) {
                return [
                    'error' => __('message.assets_limit_exceeded')
                ];
            }

            $brand = CompanyBrand::where('BrandId', $req->BrandId)->first();

            $oldBrand = CompanyBrand::where('BrandId', $req->OldBrandId)->first();

            if (!$brand || ($req->Type == UPDATE && !$oldBrand)) {
                return [
                    'error' => __('message.no_company_brand')
                ];
            }

            $itemTech = ItemTech::find($req->ItemTechId);

            $checkContract = self::checkItemContracts($req, $itemTech, $brand, $oldBrand);
            if (count($checkContract)) {
                return $checkContract;
            }

            $req = self::prepareRequest($req);
            $clientId = $userClientDetails['ClientId'];

            $itemAssignedId = $req->ItemAssignedId;
            if (!$req->ItemAssignedId) {
                //check if member exists in ItemAssigned table
                $member = ItemAssigned::firstOrCreate(['UserId' => $req->UserId, 'ClientId' => $clientId]);
                $itemAssignedId = $member->ItemAssignedId;
            } else {
                $itemAssignedId = $req->ItemAssignedId;
            }

            self::updateCommentForAutoUserAsset($req);

            $itemTechAttributes = [
                "AddressBookId" => $req->AddressBookId,
                "DepartmentId" => $req->DepartmentId,
                "PurchaseOrderNo" => $req->PurchaseOrderNo,
                "LifeCycleStatusId" => $req->LifeCycleStatusId,
                "PurchaseDt" => static::changeDateFormat($req->PurchaseDt),
                "StatusChangeDt" => $req->filled('StatusChangeDt') ?
                    static::changeDateFormat($req->StatusChangeDt) : now(),
                "ClientId" => $clientId,
                "BrandId" => $req->BrandId,
                "BrandProductId" => $req->BrandProductId,
                "WarrantyEndDt" => static::changeDateFormat($req->WarrantyEndDt),
                "Comment" => $req->Comment,
                "TechTypesId" => $req->TechTypesId,
                "TechGroupId" => $req->TechGroupId,
                "ItemAssignedId" => $itemAssignedId,
                "CostCenter" => $req->CostCenter
            ];

            $createdByUpdatedBy = self::getCreatedByUpdatedBy($req);

            if ($req->Type != UPDATE) {
                $itemTechAttributes['CreatedBy'] = $createdByUpdatedBy['CreatedBy'];
                $itemTechAttributes['UpdatedBy'] = $createdByUpdatedBy['UpdatedBy'];
                $itemTechAttributes['SupportPartnerId'] = $req->SupportPartnerId;
                $itemTechAttributes['SupplierId'] = $req->SupplierId;
                $itemTechAttributes['PaymentPartnerId'] = $req->PaymentPartnerId;
            } else {
                $itemTechAttributes['UpdatedBy'] = $createdByUpdatedBy['UpdatedBy'];
            }

            /** Retrieve asset data for assets with the same serial number or asset ID
             * This function returns an array with information about the existing assets
             * including their IDs, and flags indicating if the serial number, MAC address,
             * or asset ID already exist in the system.
             */
            $assetExists = self::checkForExistingAssets($req, $clientId);

            if ($assetExists) {
                return $assetExists;
            }

            if ($req->Type != UPDATE) {
                $itemTech = self::createItemTechRecord($req, $userClientDetails, $itemTechAttributes);

                if (is_array($itemTech) && array_key_exists('error', $itemTech)) {
                    return $itemTech;
                }

                self::saveOCSData($req, $itemTech, $userClientDetails);

                Log::channel('bulk-upload-tech')->debug('Item tech properties', [
                    'Object' => $itemTechAttributes,
                    'Timestamp' => now('UTC')
                ]);
            } else {
                DB::beginTransaction();
                $itemTech = ItemTech::find($req->ItemTechId);
                $itemTechAttributes['AssetId'] = $req->has('AssetId') && $req->AssetId ? $req->AssetId : $itemTech->AssetId;
                ItemTech::where('ItemTechId', $req->ItemTechId)->update($itemTechAttributes);
            }
            $itemTechAttributeCreated = self::handleDynamicAttributes($req, $itemTech, $userClientDetails);

            if ($req->Type == UPDATE || $itemTech && $itemTechAttributeCreated) {
                Log::channel('bulk-upload-tech')->debug('check asset and group attributes created', [
                    'Object' => array($itemTech, $itemTechAttributeCreated, $req->Type),
                    'Timestamp' => now('UTC')
                ]);

                self::handleTechCostAttributes($req, $itemTech);

                ProcessItemTech::dispatch($req->all(), $itemTech->toArray(), $itemTechAttributes, $userClientDetails, $isBulkUpload, $isBulkEdit)->onQueue('process-item-tech');
                DB::commit();
                Log::channel('bulk-upload-tech')->debug(
                    $req->Type != UPDATE ? $itemTech->ItemTechId : $req->ItemTechId,
                    [
                        'Object' => 'This line suggests current record has been committed to database.',
                        'Timestamp' => now('UTC')
                    ]
                );

                if ($isBulkEdit) {
                    return true;
                }

                return [
                    'ItemTechId' => $req->Type != UPDATE ? $itemTech->ItemTechId : $req->ItemTechId,
                    'ItemTechParentId' => $req->ItemTechParentId,
                    'BrandName' => $req->BrandName,
                    'ProductId' => $req->ProductId,
                    'AssetId' => $req->Type != UPDATE ? $itemTech->AssetId : $req->AssetId
                ];
            }

            Log::channel('bulk-upload-tech')->debug('asset record roll back', [
                'Object' => 'This line suggests
                            current record has been rolled back from database.',
                'Timestamp' => now('UTC')
            ]);
            return false;
        } catch (\Exception $e) {
            DB::rollback();
            throw new \Exception($e->getMessage());
        }
    }

    // Logs are added to track the process of asset creation
    private static function createItemTechRecord($req, $userClientDetails, $itemTechAttributes)
    {
        $user = $userClientDetails['User'];
        $clientId = $userClientDetails['ClientId'];

        $retries = 0;
        do {
            $response = [];

            // Generate AssetId
            $assetId = self::getAssetId($req, $user, $clientId, $retries);

            // Check for errors
            if (isset($assetId['error'])) {
                self::logAssetProcess('error', 'Asset ID generation failed', [
                    'ClientId' => $clientId,
                    'Retries' => $retries
                ]);
                DB::rollBack();
                return $assetId;
            }
            $itemTechAttributes['AssetId'] = $assetId;

            try {
                DB::beginTransaction();
                self::logAssetProcess('info', 'Started Creating ItemTech process', [
                    'ClientId' => $clientId,
                    'Retries' => $retries
                ]);
                $itemTech = ItemTech::create($itemTechAttributes);
                Log::channel('assets-creation-flow-data')->info('ItemTech created', [
                    'ItemTechId' => $itemTech->ItemTechId,
                    'query' => "INSERT INTO item_tech (AssetId, ClientId, BrandId, BrandProductId, TechTypesId,
                        TechGroupId, AddressBookId, DepartmentId, ItemAssignedId, PurchaseOrderNo, PurchaseDt,
                        WarrantyEndDt, StatusChangeDt, CreatedBy, UpdatedBy) VALUES ({$itemTechAttributes['AssetId']},
                        {$itemTechAttributes['ClientId']}, {$itemTechAttributes['BrandId']},
                        {$itemTechAttributes['BrandProductId']}, {$itemTechAttributes['TechTypesId']},
                        {$itemTechAttributes['TechGroupId']}, {$itemTechAttributes['AddressBookId']},
                        {$itemTechAttributes['DepartmentId']}, {$itemTechAttributes['ItemAssignedId']},
                        {$itemTechAttributes['PurchaseOrderNo']}, {$itemTechAttributes['PurchaseDt']},
                        {$itemTechAttributes['WarrantyEndDt']}, {$itemTechAttributes['StatusChangeDt']},
                        {$itemTechAttributes['CreatedBy']}, {$itemTechAttributes['UpdatedBy']})",
                    'result' => $itemTech,
                    'timestamp' => microtime(true)
                ]);
                Log::channel('bulk-asset-creation-job')->info('Item tech created with itemtech id', [
                    'RedisKey' => $req->RedisKey,
                    'ItemTechId' => $itemTech->ItemTechId,
                    'AssetId' => $itemTechAttributes['AssetId']
                ]);
                return $itemTech;
            } catch (QueryException $e) {
                DB::rollBack();
                $retries++;
                if ($e->errorInfo[1] != DUPLICATE_ENTRY || !str_contains($e->getMessage(), 'assetid')) {
                    Log::channel('bulk-asset-creation-job')->error(__('message.race_condition_asset_failed'), [
                        'currentRetries' => $retries,
                        'RedisKey' => $req->RedisKey,
                        'AssetId' => $itemTechAttributes['AssetId'],
                        'Error' => $e->getMessage()
                    ]);
                    $response = [
                        'error' => __('message.race_condition_asset_failed'),
                        'retries' => $retries
                    ];
                }

                Log::channel('bulk-asset-creation-job')->debug('Race condition occurred!', [
                    'currentRetries' => $retries,
                    'RedisKey' => $req->RedisKey,
                    'AssetId' => $itemTechAttributes['AssetId']
                ]);
            }
        } while ($retries < self::$maxRetries);

        return $response ?? [
            'error' => __('message.race_condition_asset_failed'),
            'retries' => $retries
        ];
    }

    private static function prepareRequest($req)
    {
        $req->merge([
            'PurchaseDt' => static::changeDateFormat($req->PurchaseDt),
            'WarrantyEndDt' => static::changeDateFormat($req->WarrantyEndDt),
            'StatusChangeDt' => $req->filled('StatusChangeDt') ? static::changeDateFormat($req->StatusChangeDt) : now(),
            'FirstPaymentDate' => static::changeDateFormat($req->FirstPaymentDate),
            'LastPaymentDate' => static::changeDateFormat($req->LastPaymentDate),
            'RenewalDate' => static::changeDateFormat($req->RenewalDate),
            'BudgetCurrencyID' => $req->BudgetCurrencyID ?? '1',
            'ActualPaymentCurrencyID' => $req->ActualPaymentCurrencyID ?? '1',
        ]);

        return $req;
    }

    private static function getUserClientDetails($req)
    {
        if (!$req->has('AssetDiscoverySoftwareFromCommand') && !$req->has('UI')) {
            $user = auth('api')->user();
            $userClientLink = $user->userClientLink;
            $clientId = $userClientLink->ClientId;
        } elseif ($req->has('UI')) {
            $user = User::whereHas('userClientLink', function ($query) use ($req) {
                $query->where('ClientId', $req->ClientId);
            })
            ->with([
                'userClientLink' => function ($query) use ($req) {
                    $query->where('ClientId', $req->ClientId);
                },
                'userClientLink.userClient'
            ])
            ->first();
            $clientId = $req->ClientId;
            $userClientLink = $user->userClientLink;
        } else {
            $user = (object)$req->User;
            $clientId = $req->ClientId;
            $userClientLink = (object)$req->clientLink;
        }
        return [
            'User' => $user,
            'ClientId' => $clientId,
            'UserClientLink' => $userClientLink
        ];
    }

    private static function getCreatedByUpdatedBy($req)
    {
        if ($req->has('UI')) {
            if ($req->has('Source')) {
                $createdBy = $req->AutoUserId;
                $updatedBy = $req->AutoUserId;
            } else {
                $createdBy = auth('api')->user()->UserId;
                $updatedBy = auth('api')->user()->UserId;
            }
        } elseif ($req->AssetDiscoverySoftwareFromCommand) {
            $createdBy = $req->aadUserId;
            $updatedBy = $req->aadUserId;
        } else {
            $createdBy = auth('api')->user()->UserId;
            $updatedBy = auth('api')->user()->UserId;
        }

        return [
            'CreatedBy' => $createdBy,
            'UpdatedBy' => $updatedBy
        ];
    }

    private static function checkForExistingAssets($req, $clientId)
    {
        $assetsData = self::findAssetWithSameSerialOrAssetId($req, $clientId);
        getHelperFunctions()->logData('bulk-upload-tech', 'Asset already exists', $assetsData);

        if (count($assetsData['assetIds'])) {
            return self::fetchExistingAssets($assetsData);
        }

        return false;
    }

    /**
     * check if asset(s) exists with same serial number or asset id
     * @param req Request
     * @SuppressWarnings("php:S3776")
     */
    public static function findAssetWithSameSerialOrAssetId($req, $clientId)
    { //NOSONAR
        try {
            $dynamicAttributes = array_filter(
                array_keys($req->all()),
                fn($q) => str_starts_with($q, 'DYNA_')
            );
            $assets = [];
            $existingAssetsTemp = [];
            $isSerialNoExists = false;
            $isMacAddressExists = false;
            $isEntityIdExists = false;

            foreach ($dynamicAttributes as $attribute) {
                $attr = str_replace('DYNA_', '', $attribute);
                $techAttribue = TechAttributes::findorFail($attr);

                $isSerialCheck = (
                    $techAttribue->AttributeName === 'Serial Number' ||
                    $techAttribue->AttributeName === TechAttributes::SERIAL_NO
                );
                $isMacCheck = ($techAttribue->AttributeName === MAC_ADDRESS);

                if (($isSerialCheck || $isMacCheck) && !is_null($req->{$attribute})) {
                    $itemTech = ItemTech::where([
                        'ClientId' => $clientId,
                        'BrandId' => $req->BrandId,
                        'BrandProductId' => $req->BrandProductId,
                    ])
                        ->where('ItemTechId', '<>', $req->ItemTechId)
                        ->pluck('ItemTechId')
                        ->toArray();

                    $existingAssets = ItemTechAttributes::whereIn('ItemTechId', $itemTech)
                        ->where('AttributeId', $attr)
                        ->where('TechAttributeValue', $req->{$attribute})
                        ->pluck('TechAttributeValue', 'ItemTechId')
                        ->toArray();

                    if ($isSerialCheck && count($existingAssets)) {
                        $isSerialNoExists = true;
                        $existingAssetsTemp = array_merge(
                            $existingAssetsTemp,
                            array_keys($existingAssets)
                        );
                    }
                    if ($isMacCheck && count($existingAssets)) {
                        $isMacAddressExists = true;
                        $existingAssetsTemp = array_merge(
                            $existingAssetsTemp,
                            array_keys($existingAssets)
                        );
                    }
                }
            }

            if ((!$isMacAddressExists && $isSerialNoExists) || ($isMacAddressExists && $isSerialNoExists)) {
                $assets = array_unique(array_merge($assets, $existingAssetsTemp));
            }

            if ($req->has('OCS') && $req->OCS) {
                if (isset($req->Entity) && $req->Entity === "Software") {
                    $req->merge([
                        'EntityId' => $req->Id,
                        'DataSourceId' => $req->DataSourceId ?? OCS_SOFTWARE_SOURCE_ID
                    ]);
                }

                $entityIdsArray = array_unique(explode(',', $req->EntityId));
                $entityIds = DB::table('MatchedAssets')
                    ->where('ClientId', $clientId)
                    ->where('MatchedAssetsStatus', ACTIVE)
                    ->where('DataSourceId', $req->DataSourceId)
                    ->whereIn('EntityId', $entityIdsArray)
                    ->pluck('ItemTechId')
                    ->toArray();
                $isEntityIdExists = count($entityIds) ? true : false;
                $assets = array_merge($assets, $entityIds);
            }

            $assetIdAssets = ItemTech::where('ClientId', $clientId)
                ->where('AssetId', $req->AssetId)
                ->where('ItemTechId', '<>', $req->ItemTechId)
                ->pluck('ItemTechId')
                ->toArray();
            $isAssetIdExists = count($assetIdAssets) ? true : false;

            return [
                'assetIds' => array_merge($assets, $assetIdAssets),
                'isSerialNoExists' => $isSerialNoExists,
                'isMacAddressExists' => $isMacAddressExists,
                'isAssetIdExists' => $isAssetIdExists,
                'isEntityIdExists' => $isEntityIdExists
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function fetchExistingAssets($assetsData)
    {
        $existAssets = DB::table(V_ITEM_TECH_ALIAS)
            ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
            ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'it.AddressBookId')
            ->join(LOCATIONTYPE_ALIAS, 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
            ->leftJoin(ITEMTECHATTRIBUTES_ALIAS, 'it.ItemTechId', '=', 'ita.ItemTechId')
            ->leftJoin(TECHATTRIBUTES_ALIAS, 'ita.AttributeId', '=', 'ta.TechAttributesId')
            ->select(
                'it.ClientId',
                'it.ItemTechId',
                'it.GroupName as Item',
                'it.BrandName as Brand',
                'bpm.ProductDescription',
                'it.LifeCycleStatusName as Status',
                'it.TechTypesId',
                'it.TechType',
                'it.ItemTechStatus',
                'lt.LocationTypeName as LocationId',
                'it.AssignedName as AssignId',
                'bpm.ProductId',
                'it.AssetId',
                DB::raw('ita.TechAttributeValue as AttributeValue'),
                DB::raw('ta.AttributeName as AttributeName'),
                'it.CreatedAt'
            )->whereIn('it.ItemTechId', $assetsData['assetIds'])->get();
            Log::channel('bulk-asset-creation-job')->info('Fetch Existing Assets', [
                'AssetIds' => $assetsData['assetIds'],
                'query' => sprintf(
                    "SELECT it.ClientId, it.ItemTechId, it.GroupName as Item, it.BrandName as Brand, bpm.ProductDescription, " .
                    "it.LifeCycleStatusName as Status, it.TechTypesId, it.TechType, it.ItemTechStatus, lt.LocationTypeName " .
                    "as LocationId, it.AssignedName as AssignId, bpm.ProductId, it.AssetId, ita.TechAttributeValue as " .
                    "AttributeValue, ta.AttributeName as AttributeName, it.CreatedAt FROM %s it JOIN %s bpm ON " .
                    "bpm.BrandProductId = it.BrandProductId JOIN AddressBook ab ON ab.AddressBookId = it.AddressBookId " .
                    "JOIN %s lt ON lt.LocationTypeId = ab.LocationTypeId LEFT JOIN %s ita ON it.ItemTechId = ita.ItemTechId " .
                    "LEFT JOIN %s ta ON ita.AttributeId = ta.TechAttributesId WHERE it.ItemTechId IN (%s)",
                    V_ITEM_TECH_ALIAS,
                    BRAND_PRODUCT_MASTER_ALIAS,
                    LOCATIONTYPE_ALIAS,
                    ITEMTECHATTRIBUTES_ALIAS,
                    TECHATTRIBUTES_ALIAS,
                    implode(',', $assetsData['assetIds'])
                ),
                'result' => $existAssets,
                'timestamp' => microtime(true)
            ]);

        return self::groupAndFormatAssets($existAssets, $assetsData);
    }

    private static function groupAndFormatAssets($existAssets, $assetsData)
    {
        $groupedData = $existAssets->groupBy('ItemTechId');
        $allAssets = [];
        $itemTechIds = [];

        foreach ($groupedData as $assets) {
            $data = null;
            foreach ($assets as $asset) {
                $itemTechId = $asset->ItemTechId;
                $attributeName = $asset->AttributeName;
                $attributeValue = $asset->AttributeValue;

                if (!isset($itemTechIds[$itemTechId])) {
                    $data = $asset;
                    $data->{$attributeName} = $attributeValue;
                    unset($asset->AttributeName, $asset->AttributeValue);
                    $itemTechIds[$itemTechId] = true;
                } else {
                    if ($data) {
                        $data->{$attributeName} = $attributeValue;
                        unset($asset->AttributeName, $asset->AttributeValue);
                    }
                }
            }
            $allAssets[] = $data;
        }

        return [
            'exists' => true,
            'assets' => $allAssets,
            'isMacAddressExists' => $assetsData['isMacAddressExists'],
            'message' => self::formatExistingAssetsMessage($assetsData)
        ];
    }

    private static function formatExistingAssetsMessage($assetsData)
    {
        $message = [];
        if ($assetsData['isAssetIdExists']) {
            getHelperFunctions()->logData('bulk-upload-tech', 'Inside-item-tech', 'AssetId already exists');
            array_push($message, 'Asset ID');
        }
        if ($assetsData['isSerialNoExists']) {
            getHelperFunctions()->logData('bulk-upload-tech', 'Inside-item-tech', 'Serial number already exists');
            array_push($message, 'Serial Number');
        }
        if ($assetsData['isMacAddressExists']) {
            getHelperFunctions()->logData('bulk-upload-tech', 'Inside-item-tech', 'Mac address already exists');
            array_push($message, 'Mac Address');
        }
        if ($assetsData['isEntityIdExists']) {
            array_push($message, 'Entity ID');
        }

        return __('message.asset_exists', [
            'name' => preg_replace("((.*),)", "$1 and", implode(', ', $message))
        ]);
    }

    private static function getAssetConfig($req, $user)
    {
        if ($req->has('UI')) {
            return $user->userClientLink->userClient->AssetIdConfig;
        } else {
            return !$req->has('AssetDiscoverySoftwareFromCommand') ?
                auth('api')->user()->userClientLink->userClient->AssetIdConfig :
                $req->AssetConfig;
        }
    }

    /**
     * @SuppressWarnings("php:S1142")
     */
    private static function getAssetId($req, $user, $clientId, $failOver = 0, int $incrementCount = 1) {
        self::logAssetProcess('info', 'Started asset ID generation process.', [
            'ClientId' => $clientId,
            'FailOverAttempt' => $failOver,
        ]);

        $userId = $user->UserId;
        $assetConfig = self::getAssetConfig($req, $user);

        try {
            // Case 1: AssetId configured to enter manually or Request from pipeline
            if ($assetConfig !== Client::COMPLETE || $req->has('AssetDiscoverySoftwareFromCommand')) {
                return self::handleDirectAssetId($req, $clientId, $failOver);
            }

            // Case 2: System-Generated
            return self::handleSystemGeneratedAssetId($userId, $clientId, $failOver, $incrementCount);
        } catch (\Exception $e) {
            DB::rollBack();
            self::logAssetProcess('error', 'Exception occurred while generating Asset ID.', [
                'ClientId' => $clientId,
                'ErrorMessage' => $e->getMessage(),
                'Retries' => $failOver,
            ]);

            return [
                'error' => 'Unable to generate the AssetId',
                'retries' => $failOver
            ];
        }
    }

    private static function sendAlertToAdmin($req, $userClientLink)
    {
        // send alert to admin if new attribute added
        $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::MAC_ATTRIBUTE_ADDED)->first();
        $attributes = TechAttributes::whereIn(
            'AttributeName',
            $req->RequestedOCSAttributes ?? []
        )->pluck('AttributeName', 'TechAttributesId')
            ->toArray();
        // send alert to admin/subadmins, fetch all users of admin
        $adminUsers = UserClientLinkModel::join('User as u', 'u.UserId', 'UserClientLink.UserId')
            ->where(['ClientId' => ADMIN_CLIENT_ID, 'u.UserStatus' => ACTIVE])
            ->pluck('u.UserId')->toArray();
        foreach ($attributes as $attributeId => $attributeName) {
            foreach ($adminUsers as $userId) {
                Alert::insert([
                    'ClientId' => ADMIN_CLIENT_ID,
                    'UserId' => $userId,
                    'EntityId' => 0,
                    'AlertType' => 'System',
                    'Content' => str_replace(
                        ['<Attribute>', '<TechGroup>', '<TechType>', '<ClientName>'],
                        [
                            $req->{'DYNA_' . $attributeId} . ' ' . $attributeName,
                            DB::table('TechGroup')
                                ->where('TechGroupId', $req->TechGroupId)->first()->GroupName,
                            DB::table('TechTypes')
                                ->where('TechTypesId', $req->TechTypesId)->first()->TechType,
                            DB::table('Company')
                                ->where('CompanyId', $userClientLink->CompanyId)->first()->CompanyName
                        ],
                        $template->TemplateDesc
                    ),
                    'AlertSourceTypeId' => Alert::MAC_ATTRIBUTE_ADDED
                ]);
            }
        }
    }

    private static function checkItemContracts($req, $itemTech, $brand, $oldBrand)
    {
        $locationTypeId = AddressBook::find($req->AddressBookId)->LocationTypeId;

        $manufacturerId = $brand->CompanyId;
        if ($req->Type == UPDATE) {
            $oldManufacturerId = $oldBrand->CompanyId;
        }
        $contractLocationIds = DB::table('ContractLocation')
            ->where('LocationTypeId', $locationTypeId)
            ->pluck('ContractId')->toArray();
        $contractBrandIds = DB::table('ContractBrand')
            ->where('BrandId', $req->OldBrandId)
            ->pluck('ContractId')->toArray();
        //select only those contractId which has same location and brand as in this itemtech
        $contractIds = array_intersect($contractLocationIds, $contractBrandIds);
        $manufactContract = Contract::where([
            'ContractTypeId' => 1,
            'CompanyIdTo' => isset($oldManufacturerId) ? $oldManufacturerId : $manufacturerId
        ])->whereIn('ContractId', $contractIds)
            ->distinct()
            ->pluck('ContractId')->toArray();

        if ($req->Type === UPDATE) {
            $oldLocationTypeId = AddressBook::find($itemTech->AddressBookId)->LocationTypeId;
            $dynamicContracts = ContractItemTech::join(
                'Contract as c',
                'c.ContractId',
                '=',
                'ContractItemTech.ContractId'
            )->where('ItemTechId', $req->ItemTechId)
                ->where('ContractStatusId', Contract::ACTIVE)
                ->where('IsDynamic', Contract::DYNAMIC)
                ->distinct()
                ->pluck('c.ContractId')->toArray();

            $dynamicContractsRefId = Contract::whereIn('ContractId', $manufactContract)
                ->where('IsDynamic', Contract::DYNAMIC)
                ->pluck('ContractIdReference')->toArray();
            // fetch static contract data based on item tech
            // as asset brand can be changed but it will continue to share
            $staticContractsRefId = ContractItemTech::where('ItemTechId', $req->ItemTechId)
                ->join('Contract as c', 'c.ContractId', 'ContractItemTech.ContractId')
                ->where('IsDynamic', Contract::STATIC)
                ->pluck('ContractIdReference')->toArray();

            // brand change on update will result in
            // static contract will continue to have asset
            // asset will be removed from dynamic contract
            if (
                $manufacturerId != $oldManufacturerId &&
                !$req->Commit &&
                (count($dynamicContractsRefId) ||
                    count($staticContractsRefId))
            ) {
                return [
                    'DynamicContracts' => $dynamicContractsRefId,
                    'StaticContracts' => $staticContractsRefId
                ];
            }

            if ($locationTypeId !== $oldLocationTypeId) {
                // mark all dynamic contracts current ItemTech as deleted
                ContractItemTech::whereIn('ContractId', $dynamicContracts)
                    ->where('ItemTechId', $req->ItemTechId)
                    ->update(['ContractItemTechStatus' => ContractItemTech::DELETED]);
            }
        }

        return [];
    }

    private static function getLatestAssetIdFromItemTech($clientId) {
        $lastId = DB::table('ItemTech')
            ->where('ClientId', $clientId)
            ->whereRaw('AssetId REGEXP ?', ["^{$clientId}-[0-9]+$"])
            ->selectRaw('MAX(CAST(SUBSTRING_INDEX(AssetId, "-", -1) AS UNSIGNED)) as LastAssetId')
            ->value('LastAssetId');
        // If null, return default 0
        return $lastId ? $lastId : 0;
    }

    private static function updateClientAssetIdLinkTable($userId, $clientId, $value) {
        $existingRecord = DB::table('ClientAssetIdLink')
            ->where('ClientId', $clientId)
            ->select('CreatedBy')
            ->first();

        $createdBy = $existingRecord->CreatedBy ?? $userId;

        DB::table('ClientAssetIdLink')->updateOrInsert(
            ['ClientId' => $clientId],
            [
                'LastAssetId' => $value,
                'UpdatedBy' => $userId,
                'CreatedBy' => $createdBy
            ]
        );
    }

    private static function logAssetProcess($level, $message, array $context = []) {
        $context['Timestamp'] = now('UTC');
        Log::channel('bulk-upload-tech')->{$level}($message, $context);
    }

    private static function handleDirectAssetId($data, $clientId, $failOver) {
        $assetId = $data->AssetId ?? null;
        if (!$assetId) {
            if (isset($data->UI) && ($data->UI === 'false' || $data->UI === false)) {
                return self::handleSystemGeneratedAssetId($data->UserId, $clientId, $failOver);
            }
            return [
                'error' => __('message.required_field_validation', ['name' => 'Asset ID'])
            ];
        }

        self::logAssetProcess('info', 'Asset ID fetched from request.', [
            'ClientId' => $clientId,
            'AssetId' => $assetId
        ]);

        return $assetId;
    }

    private static function handleSystemGeneratedAssetId($userId, $clientId, $failOver, int $incrementCount = 1) {
        DB::beginTransaction();
        $lastAssetId = null;

        $lastAssetId = DB::table('ClientAssetIdLink')
            ->where('ClientId', $clientId)
            ->lockForUpdate()
            ->value('LastAssetId');

        self::logAssetProcess('info', 'Fetched LastAssetId with lock.', [
            'ClientId' => $clientId,
            'LastAssetId' => $lastAssetId
        ]);

        if ($failOver > 0 || is_null($lastAssetId)) {
            $lastAssetId = self::getLatestAssetIdFromItemTech($clientId);
            self::logAssetProcess('info', 'Fetched latest AssetId from ItemTech.', [
                'ClientId' => $clientId,
                'FailOverAttempt' => $failOver,
                'LastAssetId' => $lastAssetId
            ]);
        }
        if (!is_null($lastAssetId)) {
            $lastAssetId+= $incrementCount;
            self::updateClientAssetIdLinkTable($userId, $clientId, $lastAssetId);

            DB::commit();

            $generatedId = "{$clientId}-{$lastAssetId}";
            self::logAssetProcess('info', 'System-generated Asset ID committed.', [
                'ClientId' => $clientId,
                'AssetId' => $generatedId
            ]);

            return $generatedId;
        }

        DB::rollBack();
        return [
            'error' => 'Unable to generate the AssetId',
            'retries' => $failOver
        ];
    }

    /**
     * This function replaces the comment if the Asset is created by a autouser and have dataSourceId
     */
    private static function updateCommentForAutoUserAsset(&$req)
    {
        if (isset($req->Comment, $req->AutoUserId, $req->DataSourceId) && $req->Comment == '') {
            $dataSourceName = DB::table('DataSource')
                ->where('DataSourceId', $req->DataSourceId)
                ->where('Status', ACTIVE)
                ->value('SourceName');

            $req->merge([
                'Comment' => __('message.asset_created_from', ['name' => $dataSourceName]),
            ]);
        }
    }
}
