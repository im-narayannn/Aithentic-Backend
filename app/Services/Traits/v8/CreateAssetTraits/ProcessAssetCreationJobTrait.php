<?php

namespace App\Services\Traits\v8\CreateAssetTraits;

use App\Events\v8\ExportFiles;
use App\Jobs\v8\AssetLimitNotification;
use App\Jobs\v8\AssetTriggerJob;
use App\Jobs\v8\GetMemberAndPartnerForSharedAssets;
use App\Jobs\v8\RemoveTechFiles;
use App\Jobs\v8\TechAlert;
use App\Models\User\UserClientLink as UserClientLinkModel;
use Illuminate\Support\Facades\DB;
use App\Models\Technology\BrandProductMaster;
use App\Models\Technology\ItemTechAttributes;
use App\Models\User\User;
use App\Models\Technology\ItemTech;
use App\Models\User\UserClientLink;
use App\Models\Technology\TechAttributes;
use App\Models\Address\AddressBook;
use App\Models\Company\CompanyBrand;
use App\Models\Company\CompanyClientLink;
use App\Models\Contract\Contract;
use App\Models\Contract\ContractItemTech;
use App\Models\Technology\CostTypeAttribute;
use App\Models\Technology\ItemTechLog;
use App\Models\Technology\TechCost;
use App\Models\Technology\TechCostAttribute;
use App\Models\Technology\TechCostItemTechLink;
use App\Models\Technology\TechGroupTechTypeLink;
use App\Models\Technology\TechGroupTypeTechAttrbuteLink;
use App\Models\Technology\TechTypeTechAttributeLink;
use App\Models\Transaction\Subscription;
use Exception;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use App\Models\Alerts\Alert;
use App\Models\Clients\ClientAlertConfig;
use App\Models\Clients\ClientRole;
use App\Models\Contract\ContractLocation;
use App\Models\ItemTechMacSourceLink;
use App\Models\MacAddressItemTechLink;
use App\Models\MacAddressModel;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use App\Services\v8\Technology;
/**
 * @SuppressWarnings("php:S112")
 */
trait ProcessAssetCreationJobTrait
{
    private const DEL = '$$Del';
    private static function sendAlertToAdmin($req, $userClientLink)
    {
        try {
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
        } catch (\Exception $e) {
            Log::channel('process-item-tech-job')->info('Error Occured while processing item tech job in function sendAlertToAdmin', [
                'Object' => $req,
                'Error' => $e,
                'Timestamp' => now('UTC')
            ]);
        }
    }

    private static function saveUpdateTechLogs($req, $itemTech, $attr, $assigned, $department)
    {
        try {
            $locationChange = false;

            foreach ($attr as $key => $value) {
                if (in_array($key, ['Comment', 'ClientId'])) {
                    continue; // Skip non-loggable keys
                }

                $oldValue = $itemTech->{$key} ?? null;
                if ($key === 'LifeCycleStatusId') {
                    $oldStatus = DB::table('LifeCycleStatus')->where('LifeCycleStatusId', $oldValue)->first();
                    $newStatus = DB::table('LifeCycleStatus')->where('LifeCycleStatusId', $value)->first();
                    if ($newStatus && $oldStatus && $newStatus->LifeCycleStatusName != $oldStatus->LifeCycleStatusName) {
                        static::insertInLog(
                            $req->ItemTechId,
                            $key,
                            $value,
                            $attr['Comment'],
                            $attr['UpdatedBy'],
                            now(),
                            $oldStatus->LifeCycleStatusName,
                            $newStatus->LifeCycleStatusName,
                            $assigned,
                            $department
                        );
                    }
                    continue; // Skip further processing for LifeCycleStatusId
                }

                if ($oldValue != $value) {
                    static::insertInLog(
                        $req->ItemTechId,
                        $key,
                        $attr['LifeCycleStatusId'],
                        $attr['Comment'],
                        $attr['UpdatedBy'],
                        now(),
                        ItemTechLog::setValue($key, $oldValue),
                        ItemTechLog::setValue($key, $value),
                        $assigned,
                        $department,
                        ItemTechLog::UPDATE,
                        $oldValue,
                        $value
                    );
                    if ($key === 'AddressBookId') {
                        $locationChange = true;
                    }
                }
            }

            return $locationChange;
        } catch (\Exception $e) {
            Log::channel('process-item-tech-job')->info('Error Occured while processing item tech job in function saveUpdateTechLogs', [
                'Object' => $req,
                'Error' => $e,
                'Timestamp' => now('UTC')
            ]);
        }
    }


    // create technology log
    public static function insertInLog(...$req)
    {
        $itemTechId = $req[0];
        $areaChanged = $req[1];
        $statusId = $req[2];
        $comment = $req[3];
        $updatedBy = $req[4];
        $updatedAt = $req[5];
        $oldValue = $req[6];
        $newValue = $req[7];
        $assigned = $req[8];
        $department = $req[9];
        $isUpdate = $req[10] ?? 1;
        $oldEntityId = $req[11] ?? null;
        $newEntityId = $req[12] ?? null;
        try {
            ItemTechLog::create([
                'ItemTechId' => $itemTechId,
                'AreaChanged' => $areaChanged,
                'ItemTechStatus' => $statusId,
                'Comment' => $comment,
                'UpdatedBy' => $updatedBy,
                'UpdatedAt' => $updatedAt,
                'OldValue' => $oldValue,
                'OldEntityId' => $oldEntityId,
                'NewValue' => $newValue,
                'NewEntityId' => $newEntityId,
                'AssignedTo' => $assigned,
                'Department' => $department,
                'IsUpdate' => $isUpdate
            ]);
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    private static function handlePartners($req, $itemTech, $attr, $assigned, $department)
    {
        try {
            $partners = [];
            if (isset($req->SupplierId) && $req->SupplierId) {
                $partners['SupplierId'] = $req->SupplierId;
            }
            if (isset($req->SupportPartnerId) && $req->SupportPartnerId) {
                $partners['SupportPartnerId'] = $req->SupportPartnerId;
            }

            if ($req->Type == UPDATE) {
                self::getItemPartners($partners, $req->ItemTechId, UPDATE, $itemTech, $attr, $assigned, $department);
            }
        } catch (\Exception $e) {
            Log::channel('process-item-tech-job')->info('Error Occured while processing item tech job in function handlePartners', [
                'Object' => $req,
                'Error' => $e,
                'Timestamp' => now('UTC')
            ]);
        }
    }

    /**
     * update item with new partners
     *
     * @param arrayofSupplierSupport,itemTechId
     * @return bool
     */
    public static function getItemPartners(
        $arr,
        $itemTechId,
        $type = null,
        $itemTech = null,
        $attr = [],
        $assigned = null,
        $department = null
    ) {
        try {
            $oldData = ItemTech::where('ItemTechId', $itemTechId)->first();
            $data = ItemTech::where('ItemTechId', $itemTechId)->update($arr);
            // this condition is executed when supplier/support partner is updated from edit page
            if ($type == UPDATE) {
                if (array_key_exists('SupplierId', $arr) && $oldData->SupplierId != $arr['SupplierId']) {
                    static::insertInLog(
                        $itemTechId,
                        'SupplierId',
                        $attr['LifeCycleStatusId'],
                        $attr['Comment'],
                        $attr['UpdatedBy'],
                        now(),
                        ItemTechLog::setValue('SupplierId', $itemTech->{'SupplierId'}),
                        ItemTechLog::setValue('SupplierId', $arr['SupplierId']),
                        $assigned,
                        $department
                    );
                }

                if (
                    array_key_exists('SupportPartnerId', $arr) &&
                    $oldData->SupportPartnerId != $arr['SupportPartnerId']
                ) {
                    static::insertInLog(
                        $itemTechId,
                        'SupportPartnerId',
                        $attr['LifeCycleStatusId'],
                        $attr['Comment'],
                        $attr['UpdatedBy'],
                        now(),
                        ItemTechLog::setValue('SupportPartnerId', $itemTech->{'SupportPartnerId'}),
                        ItemTechLog::setValue('SupportPartnerId', $arr['SupportPartnerId']),
                        $assigned,
                        $department
                    );
                }
            }
            return $data;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * @SuppressWarnings("php:S3776")
     */
    private static function saveOCSData($req, $itemTechCreated, $userClientLink)
    {
        $user = $userClientLink['User'];
        $clientId = $userClientLink['ClientId'];
        if (!$req->has('OCS') && !$req->has('AssetDiscoverySoftwareFromCommand')) {
            static::insertInLog(
                $itemTechCreated->ItemTechId,
                'Created At',
                $itemTechCreated->LifeCycleStatusId,
                $itemTechCreated->Comment,
                $itemTechCreated->UpdatedBy,
                $itemTechCreated->UpdatedAt,
                '',
                ItemTechLog::setValue('Technology', now()),
                $itemTechCreated->ItemAssignedId,
                null,
                1
            );
        }

        if ($req->has('OCS') && $req->OCS) {
            if (isset($req->Entity) && $req->Entity === "Software") {
                $req->merge([
                    'EntityId' => $req->Id,
                    'DataSourceId' => $req->DataSourceId ?? OCS_SOFTWARE_SOURCE_ID
                ]);
            }

            $entityIdsArray = array_unique(explode(',', $req->EntityId));

            foreach ($entityIdsArray as $value) {
                if ($req->DataSourceId == OCS_AGENT_SOURCE_ID) {
                    insertMultipleMacAddress(
                        $req->ClientId,
                        $req->UserId,
                        $itemTechCreated->ItemTechId,
                        $value,
                        OCS_AGENT_SOURCE_ID
                    );
                }
                DB::table("MatchedAssets")
                    ->insert([
                        'ClientId' => $clientId,
                        'ItemTechId' => $itemTechCreated->ItemTechId,
                        'EntityId' => $value,
                        'DataSourceId' => $req->DataSourceId,
                        'MatchType' => 'Created',
                        MA_STATUS => ACTIVE,
                        'CreatedBy' => $itemTechCreated->CreatedBy,
                        'UpdatedBy' => $itemTechCreated->CreatedBy
                    ]);
            }
            $updateBy = ($req->AssetDiscoverySoftwareFromCommand) ?
                $req->aadUserId :
                $itemTechCreated->UpdatedBy;
            $comment = ($req->AssetDiscoverySoftwareFromCommand) ? $req->Comment :
                __('message.created_by', ['name' => 'Asset Discovery']);

            // Insert in itemTechLog for OCS
            static::insertInLog(
                $itemTechCreated->ItemTechId,
                'Created At',
                $itemTechCreated->LifeCycleStatusId,
                $comment,
                $updateBy,
                $itemTechCreated->UpdatedAt,
                '',
                ItemTechLog::setValue('Technology', now()),
                null,
                null,
                1
            );
        }
    }

    private static function handleDynamicAttributes($req, $itemTechCreated, $userClientLink)
    {
        $user = $userClientLink['User'];
        $clientId = $userClientLink['ClientId'];
        $attributeKeys = preg_grep('/^DYNA_/', array_keys($req->all()));

        static::changeDynamicDateFormat($attributeKeys, "DYNA", $req);
        return self::createItemtechAttributes(
            $attributeKeys,
            $req->all(),
            $req->Type != UPDATE
                ? $itemTechCreated->ItemTechId
                : $req->ItemTechId,
            $user->UserId,
            $clientId,
            $req
        );
    }

    public static function changeDynamicDateFormat($attributes, $attributeType, &$req)
    {
        try {
            $tableName = ($attributeType === 'DYNA') ? 'TechAttributes' : 'CostTypeAttribute';
            $attributeId = ($attributeType === 'DYNA') ? 'TechAttributesId' : 'CostTypeAttributeId';
            $dateFormatIds = DB::table($tableName)
                ->where('DataType', "DateTime")
                ->pluck($attributeId)
                ->toArray();
            foreach ($attributes as $value) {
                //get the attribute id from the key
                $attributesId = ltrim(strrchr($value, '_'), '_');
                if (in_array($attributesId, $dateFormatIds)) {
                    $req->merge([$value => static::changeDateFormat($req->$value)]);
                }
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * insert dynamic attributes value in ItemTechAttributes table
     */
    public static function createItemtechAttributes($attributeKeys, $attributes, $itemTechId, $userId, $clientId, $req)
    {
        try {
            $res = preg_replace('/^DYNA_/', '', array_filter($attributeKeys, fn($el) => str_starts_with($el, 'DYNA_')));

            $techAttributes = self::prepareItemTechAttributeData($res, $attributes, $itemTechId);
            $array = $techAttributes["TechAttributes"];
            $macAttributeArray = $techAttributes["MacAddressAtrribute"];
            $macAddressType = null;
            if (!empty($macAttributeArray)) {
                $macAddressType = self::getMacAddressType($techAttributes);
            }

            self::removeAttributeName($array);
            if ($attributes['Type'] != UPDATE) {
                return self::handleNewAttributes($array, $macAttributeArray, $macAddressType, $clientId, $req, $userId);
            } else {
                return self::handleUpdateAttributes([
                    'res' => $res,
                    'attributes' => $attributes,
                    'itemTechId' => $itemTechId,
                    'array' => $array,
                    'macAttributeArray' => $macAttributeArray,
                    'macAddressType' => $macAddressType,
                    'req' => $req,
                    'userId' => $userId,
                    'clientId' => $clientId
                ], $req);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function removeAttributeName(&$array)
    {
        foreach ($array as &$arrayAttribute) {
            unset($arrayAttribute['AttributeName']);
        }
    }

    private static function handleNewAttributes($array, $macAttributeArray, $macAddressType, $clientId, $req, $userId)
    {
        getHelperFunctions()->logData("bulk-upload-tech", 'Asset attributes', $array);

        if (!empty($macAttributeArray)) {
            self::createOrUpdateMacAddress($macAttributeArray, $macAddressType, $clientId, $req, $userId);
        }
        $itemTechAttribute = ItemTechAttributes::insert($array);

        getHelperFunctions()->logData("bulk-upload-tech", 'Group attributes created', $itemTechAttribute);

        return $itemTechAttribute ? true : false;
    }

    private static function handleUpdateAttributes($params, $req)
    {
        [
            'res' => $res,
            'attributes' => $attributes,
            'itemTechId' => $itemTechId,
            'array' => $array,
            'macAttributeArray' => $macAttributeArray,
            'macAddressType' => $macAddressType,
            'req' => $req,
            'userId' => $userId,
            'clientId' => $clientId
        ] = $params;

        $item = ItemTech::find($itemTechId);
        $itemTechAttribute = null;
        self::checkAndMarkOldAttributes($res, $attributes, $itemTechId, $item);
        self::handleOcsAttributes($res, $attributes, $itemTechId, $item);

        foreach ($array as $attr) {
            $itemAttribute = ItemTechAttributes::where([
                'ItemTechId' => $attributes['ItemTechId'],
                'AttributeId' => $attr['AttributeId']
            ])->first();
            $newAttr = self::getNewlyAddedTechAttribute($req->TechTypesId, $req->TechGroupId, $attributes['ItemTechId']);


            if (in_array($attr['AttributeId'], $newAttr) && !empty($attr['TechAttributeValue'])) {
                self::insertAttributeLog($attributes, $item, $attr, $itemAttribute);
            }


            $newAttr = self::getNewlyAddedTechAttribute($req->TechTypesId, $req->TechGroupId, $attributes['ItemTechId']);

            if (in_array($attr['AttributeId'], $newAttr) && !empty($attr['TechAttributeValue'])) {
                self::insertAttributeLog($attributes, $item, $attr, $itemAttribute);
            }

            if ($itemAttribute && $itemAttribute->TechAttributeValue != $attr['TechAttributeValue']) {
                self::insertAttributeLog($attributes, $item, $attr, $itemAttribute);
            }

            $itemTechAttribute = ItemTechAttributes::updateOrInsert([
                'ItemTechId' => $attributes['ItemTechId'],
                'AttributeId' => $attr['AttributeId']
            ], $attr);

            if (!empty($macAttributeArray) && $attr['AttributeId'] == $macAttributeArray["AttributeId"]) {
                self::createOrUpdateMacAddress($macAttributeArray, $macAddressType, $clientId, $req, $userId);
            }
        }

        return $itemTechAttribute ? true : false;
    }


    private static function checkAndMarkOldAttributes($res, $attributes, $itemTechId, $item)
    {
        if ($attributes['OldBrandProductId'] != $attributes['BrandProductId']) {
            $product = BrandProductMaster::where('BrandProductId', $attributes['OldBrandProductId'])->first();
            $allTechAttributes = self::getGlobalAndGroupAttributes($product);

            foreach ($allTechAttributes as $attributeId) {
                if (!in_array($attributeId, $res)) {
                    $itemAttribute = ItemTechAttributes::where([
                        'AttributeId' => $attributeId,
                        'ItemTechId' => $itemTechId
                    ])->first();

                    ItemTechAttributes::where([
                        'AttributeId' => $attributeId,
                        'ItemTechId' => $itemTechId
                    ])->update(['TechAttributeValue' => '']);

                    self::insertInLog(
                        $attributes['ItemTechId'],
                        TechAttributes::find($attributeId)->AttributeName . self::DEL,
                        $item->LifeCycleStatusId,
                        $item->Comment,
                        $item->UpdatedBy,
                        $item->UpdatedAt,
                        is_null($itemAttribute) ? '' : $itemAttribute->TechAttributeValue,
                        '',
                        null,
                        null
                    );
                }
            }
        }
    }

    private static function handleOcsAttributes($res, $attributes, $itemTechId, $item)
    {
        $ocsAttributes = DB::table('TechAttributes')
            ->selectRaw(
                'TechAttributesId as TechAttributeId,
                AttributeName as Name,
                DataType as Type,
                Null as ValueList,
                IsMandatory as Mandatory,
                TechAttributesStatus as Status,
                null as DisplayOrder,
                null as GroupName,
                max_length as maxlength,
                UnitOfMeasure'
            )
            ->whereIn(
                'AttributeName',
                [
                    TechAttributes::COMPUTER_HOSTNAME,
                    'IP Address',
                    'Serial Number',
                    'Mac Address'
                ]
            )
            ->where('TechAttributesStatus', User::ACTIVE)
            ->whereNotIn('TechAttributesId', $res)
            ->pluck('TechAttributeId')->toArray();

        foreach ($ocsAttributes as $attributeId) {
            $itemAttribute = ItemTechAttributes::where([
                'AttributeId' => $attributeId,
                'ItemTechId' => $itemTechId
            ])->first();

            if ($itemAttribute && $itemAttribute->TechAttributeValue) {
                ItemTechAttributes::where([
                    'AttributeId' => $attributeId,
                    'ItemTechId' => $itemTechId
                ])->update(['TechAttributeValue' => '']);

                self::insertInLog(
                    $attributes['ItemTechId'],
                    TechAttributes::find($attributeId)->AttributeName . self::DEL,
                    $item->LifeCycleStatusId,
                    $item->Comment,
                    $item->UpdatedBy,
                    $item->UpdatedAt,
                    $itemAttribute->TechAttributeValue,
                    '',
                    null,
                    null
                );
            }
        }
    }

    private static function insertAttributeLog($attributes, $item, $attr, $itemAttribute)
    {
        self::insertInLog(
            $attributes['ItemTechId'],
            TechAttributes::find($attr['AttributeId'])->AttributeName,
            $item->LifeCycleStatusId,
            $item->Comment,
            $item->UpdatedBy,
            $item->UpdatedAt,
            is_null($itemAttribute) ? '' : $itemAttribute->TechAttributeValue,
            $attr['TechAttributeValue'],
            null,
            null
        );
    }

    private static function getGlobalAndGroupAttributes($product)
    {
        $techAttributes = TechTypeTechAttributeLink::with('techAttribute')
            ->where(['TechTypesId' => $product->TechTypesId])
            ->whereHas('techAttribute', fn($q) => $q->where('TechAttributesStatus', 'Active'))
            ->pluck('TechAttributeId')->toArray();

        $techGroupLinkId = TechGroupTechTypeLink::where([
            'TechGroupId' => $product->TechGroupId,
            'TechTypesId' => $product->TechTypesId
        ])->first();

        if ($techGroupLinkId) {
            $groupAndTypeLinkedAttributes = TechGroupTypeTechAttrbuteLink::with('techAttribute')
                ->where([
                    'TechGroupTypeId' => $techGroupLinkId->TechGroup_TechType_LinkId,
                    'Status' => 'Active'
                ])
                ->whereHas('techAttribute', fn($q) => $q->where('TechAttributesStatus', 'Active'))
                ->pluck('TechAttributeId')->toArray();

            $techAttributes = array_unique(array_merge($techAttributes, $groupAndTypeLinkedAttributes));
        }

        return $techAttributes;
    }


    private static function handleDocuments($req, $itemTechCreated, $getItemTechId, $isBulkUpload, $user)
    {
        try {
            $fileNames = [];
            $itemTechId = $req->Type !== UPDATE ? $itemTechCreated->ItemTechId : $req->ItemTechId;

            // Fetch old and remaining files
            $oldFiles = DB::table('ItemTechDocumentLink')
                ->where('ItemTechId', $itemTechId)
                ->pluck('DocumentOriginalName')
                ->toArray();

            $remainFiles = DB::table('ItemTechDocumentLink')
                ->where('ItemTechId', $itemTechId)
                ->whereNotIn('DocumentBucketKey', $req->ItemTechDeleteDoc ?? [])
                ->pluck('DocumentOriginalName')
                ->toArray();

            // Collect new files
            foreach ($req->ItemTechDocLink as $file) {
                if (array_key_exists('DocumentLinkDB', $file)) {
                    $fileNames[] = [
                        'DocumentBucketKey' => $file['DocumentBucketKey'],
                        'DocumentLink' => $file['DocumentLinkDB'],
                        'DocumentOriginalName' => $file['DocumentOriginalName'],
                        'ItemTechId' => $itemTechId,
                    ];
                }
            }

            // Handle file deletions if specified
            if (!empty($req->ItemTechDeleteDoc)) {
                $newParamForRemoveFiles = (object)['DocumentBucketKey' => $req->ItemTechDeleteDoc];
                self::removeFiles($newParamForRemoveFiles);
            }

            // Dispatch socket event for non-bulk uploads
            if (!$isBulkUpload) {
                $userId = $req->has('AssetDiscoverySoftwareFromCommand') || isset($req->UI)
                    ? $req->UserId
                    : $user->UserId;

                $clientId = $req->has('AssetDiscoverySoftwareFromCommand') || isset($req->UI)
                    ? $req->ClientId
                    : $user->ClientId;

                GetMemberAndPartnerForSharedAssets::dispatch($userId, $clientId, $getItemTechId);
            }

            // Combine remaining and new file names
            $newImages = implode(
                ',',
                array_merge($remainFiles, array_column($fileNames, 'DocumentOriginalName'))
            );

            return [
                'newImages' => $newImages,
                'oldFiles' => $oldFiles,
                'fileNames' => $fileNames
            ];
        } catch (Exception $e) {
            Log::channel('process-item-tech-job')->info('Error Occured while processing item tech job in function handleDocuments', [
                'Object' => $req,
                'Error' => $e->getMessage(),
                'Timestamp' => now('UTC')
            ]);
        }
    }

    /**
     * delete files from s3
     */
    public static function removeFiles($req)
    {
        try {
            RemoveTechFiles::dispatch($req->DocumentBucketKey, 'TechnologyDocs/'.generateClientFolderName());
            return DB::table('ItemTechDocumentLink')->whereIn('DocumentBucketKey', $req->DocumentBucketKey)->delete();
        } catch (Exception $e) {
             throw new Exception($e->getMessage());
        }
    }

    /**
     * @SuppressWarnings("php:S3776")
     */
    private static function createOrUpdateMacAddress(array $macAddressAttributeData, string $macAddressType, string $clientId, $req, string $userId): void
    {
        try {
            $macAddress = $macAddressAttributeData["TechAttributeValue"];
            $itemTechId = $macAddressAttributeData["ItemTechId"];
            $dataSourceId = isset($req->OCS) && $req->OCS ? $req->DataSourceId : 5;
            $macAddressExist = self::checkMacAddressExist($macAddress, $clientId, $itemTechId);
            /** Check if mac address is exist it mean it will be updated but then check does they have same
             *  type if not then update it
             * and if mac address does not exist then create it while creating we check if the mac adrees is
             * exist in our mac address table as it contain only unique records but if the type are different then
             * upate the type then create the record for respective client or itemtech on there respective table
             **/
            if (($macAddress == "" || $macAddress == null) && $itemTechId) {
                self::updateMacAddressStatus($itemTechId, User::DELETED, $userId);
            } elseif ($macAddressExist) {
                if ($macAddressExist->Type != $macAddressType && $macAddressExist->Type != MacAddressModel::VIRTUAL_MAC) {
                    MacAddressModel::where('MacAddressId', $macAddressExist->MacAddressId)
                        ->update([
                            'Type' => $macAddressType,
                            "UpdatedBy" => $userId
                        ]);
                }
            } else {
                $mac = MacAddressModel::where('MacAddress', $macAddress)->first();
                if (!$mac) {
                    $createMacAddress = MacAddressModel::create([
                        'MacAddress' => $macAddress,
                        'Type' => $macAddressType,
                        'ClientId' => $clientId,
                        "CreatedBy" => $userId,
                        "UpdatedBy" => $userId
                    ]);
                } elseif ($mac->Type != $macAddressType && $mac->Type != MacAddressModel::VIRTUAL_MAC) {
                    MacAddressModel::where('MacAddressId', $mac->MacAddressId)
                        ->update([
                            'Type' => $macAddressType,
                            "UpdatedBy" => $userId
                        ]);
                    $createMacAddress =  MacAddressModel::where('MacAddressId', $mac->MacAddressId)->first();
                } else {
                    $createMacAddress = $mac;
                }
                $createdMacAddressItemTechLink = MacAddressItemTechLink::updateOrCreate([
                    'ItemTechId' => $itemTechId,
                ], [
                    'MacAddressId' => $createMacAddress->MacAddressId,
                    'ItemTechId' => $itemTechId,
                    'ClientId' => $clientId,
                    "Status" => User::ACTIVE,
                    "CreatedBy" => $userId,
                    "UpdatedBy" => $userId
                ]);
                ItemTechMacSourceLink::updateOrCreate([
                    'MacAddressItemTechLinkId' => $createdMacAddressItemTechLink->MacAddressItemTechLinkId,
                ], [
                    'DataSourceId' => $dataSourceId,
                    'MacAddressItemTechLinkId' => $createdMacAddressItemTechLink->MacAddressItemTechLinkId,
                    "Status" => User::ACTIVE,
                    "CreatedBy" => $userId,
                    "UpdatedBy" => $userId
                ]);
            }
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * function to prepare the attributes data basically we are separting the mac address attribute from the rest of the attributes
     * as our mac address is storing in different tables now which are: -
     *! [ MacAddress, MacAddressItemTechLink, ItemTechMacSourceLink]
     */
    private static function prepareItemTechAttributeData($res, $attributes, $itemTechId): array
    {
        try {
            $array = array();
            $macAddressAttribute = null;
            foreach ($res as $row) {
                $attributeInfo = TechAttributes::find($row);
                $createAttr = array();
                $dataType = $attributeInfo->DataType;
                $createAttr['UnitOfMeasure'] = $attributeInfo->UnitOfMeasure;
                if ($attributes['DYNA_' . $row]) {
                    if ($dataType == 'Date' || $dataType == 'DateTime') {
                        $createAttr['TechAttributeValue'] = static::changeDateFormat($attributes['DYNA_' . $row]);
                    } else {
                        $createAttr['TechAttributeValue'] = $attributes['DYNA_' . $row];
                    }
                } else {
                    $createAttr['TechAttributeValue'] = '';
                }
                $createAttr['AttributeId'] = $row;
                $createAttr['ItemTechId'] = $itemTechId;
                $createAttr['AttributeName'] = $attributeInfo->AttributeName;
                array_push($array, $createAttr);
            }
            $macAddressAttribute = getHelperFunctions()->filterTechAttribiute($array, TechAttributes::MAC_ADDRESS);
            return [
                "TechAttributes" => $array,
                "MacAddressAtrribute" => $macAddressAttribute
            ];
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     *! STORING THE MAC ADDRESS ATTRIBUTE FUNCTIONS
     */
    /**
     * Function to get the mac address type whether it is physical or virtual
     * this function check on the entire dataset rather than check for the
     * particular client
     */
    private static function getMacAddressType(array $attribute): string
    {
        try {
            $serialNumberAttribute = getHelperFunctions()->filterTechAttribiute(
                $attribute["TechAttributes"],
                TechAttributes::SERIAL_NO
            );

            // filter mac address from the attributes
            $macAddress = $attribute["MacAddressAtrribute"]["TechAttributeValue"];
            $itemTech = self::checkMacAddressExist($macAddress);
            if (!$itemTech) {
                return MacAddressModel::PHYSCIAL_MAC;
            }
            $serialNumberExist = null;
            if(!empty($serialNumberAttribute)){
                $serialNumberExist = self::checkSerialNumberExist($serialNumberAttribute);

            }
            return ($serialNumberExist)
                ? MacAddressModel::PHYSCIAL_MAC
                : MacAddressModel::VIRTUAL_MAC;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private static function checkMacAddressExist(string $macAddress, string $clientId = null, string $itemTechId = null): mixed
    {
        try {
            return MacAddressModel::leftJoin('MacAddressItemTechLink as mitl', 'mitl.MacAddressId', 'MacAddress.MacAddressId')
                ->where([
                    'MacAddress.MacAddress' => $macAddress
                ])->when($clientId != null, function ($query) use ($clientId) {
                    $query->where('mitl.ClientId', $clientId);
                })
                ->when($itemTechId != null, function ($query) use ($itemTechId) {
                    $query->where('mitl.ItemTechId', $itemTechId);
                })
                ->first();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
    private static function checkSerialNumberExist(array $serialNumberData): mixed
    {
        try {
            $serialNumberAttributeId = $serialNumberData["AttributeId"];
            $attributeValue = $serialNumberData["TechAttributeValue"];
            return ItemTechAttributes::where([
                'AttributeId' => $serialNumberAttributeId,
                'TechAttributeValue' => $attributeValue
            ])
                ->exists();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private static function updateMacAddressStatus(string $itemTechId, string $status, string $userId): bool
    {
        try {
            $macAddressItemTechLinkId =  MacAddressItemTechLink::where('ItemTechId', $itemTechId)
                ->value('MacAddressItemTechLinkId');
            return DB::transaction(function () use ($itemTechId, $status, $macAddressItemTechLinkId, $userId) {
                $updates = [
                    MacAddressItemTechLink::where('ItemTechId', $itemTechId)
                        ->update([
                            'Status' => $status,
                            "UpdatedBy" => $userId
                        ]),
                    ItemTechMacSourceLink::where('MacAddressItemTechLinkId', $macAddressItemTechLinkId)
                        ->update([
                            'Status' => $status,
                            "UpdatedBy" => $userId
                        ])
                ];
                return !in_array(0, $updates, true);
            });
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public static function handleTechCostAttributes($req, $itemTechCreated)
    {
        // Get all keys that start with 'TECHDYNA_'
        $keysStartingWithTechDyna = preg_grep('/^TECHDYNA_/', array_keys($req->all()));

        // Filter out keys with null values
        $exceptCost = array_filter($keysStartingWithTechDyna, function ($key) use ($req) {
            return $req[$key] !== null;
        });

        static::changeDynamicDateFormat($exceptCost, "TECHDYNA", $req);

        self::createUpdateTechCost(
            $req,
            $req->all(),
            $req->Type != UPDATE ? $itemTechCreated->ItemTechId : $req->ItemTechId,
            $exceptCost
        );
    }

    /**
     * insert or update tech cost
     * @SuppressWarnings("php:S3776")
     */
    public static function createUpdateTechCost($req, $attributes, $itemTechId, $attributeKeys)
    {
        try {
            DB::beginTransaction();
            $techCostLink = TechCostItemTechLink::where('ItemTechId', $itemTechId)->first();
            $techCostId = $techCostLink ? $techCostLink->TechCostId : null;
            $costData = $req->only(
                'CostTypeId',
                'PaymentTypeId',
                'PaymentPeriodId',
                'FirstPaymentDate',
                'LastPaymentDate',
                'BudgetPaymentValue',
                'LastActualPaymentValue',
                'ActualPaymentCurrencyID',
                'BudgetCurrencyID',
                'RenewalDate',
                'PaymentPartnerId'
            );
            if (!$req->has('AssetDiscoverySoftwareFromCommand') && !$req->has('UI')) {
                $user = auth('api')->user();
                $clientId = $user->userClientLink->ClientId;
                $costData['ClientId'] = $clientId;
            } else {
                $costData['ClientId'] = $req->ClientId;
            }
            // Replace the comma from string and convert it into a double data type
            $costData['BudgetPaymentValue'] = $req->BudgetPaymentValue
                ? (float)str_replace(',', '', $req->BudgetPaymentValue)
                : null;
            $costData['LastActualPaymentValue'] = $req->LastActualPaymentValue
                ? (float)str_replace(',', '', $req->LastActualPaymentValue)
                : null;
            $item = ItemTech::find($itemTechId);
            if ($req->has('UI') && !$req->has('Source')) {
                $attr['UpdatedBy'] = auth('api')->user()->UserId;
            } elseif ($req->has('UI') && $req->has('Source')) {
                $attr['UpdatedBy'] = $req->AutoUserId;
            } elseif ($req->AssetDiscoverySoftwareFromCommand) {
                $attr['UpdatedBy'] = $req->aadUserId;
            } else {
                $attr['UpdatedBy'] = auth('api')->user()->UserId;
            }
            // update changed attributes in itemtechlog table
            if ($techCostId) {
                $techCostDetails = TechCost::find($techCostId);
                foreach ($costData as $key => $val) {
                    if ($techCostDetails->{$key} != $val) {
                        static::insertInLog(
                            $itemTechId,
                            $key,
                            $item->LifeCycleStatusId,
                            $item->Comment,
                            $item->UpdatedBy,
                            $item->UpdatedAt,
                            ItemTechLog::setValue($key, $techCostDetails->{$key}),
                            ItemTechLog::setValue($key, $costData[$key]),
                            null,
                            null
                        );
                    }
                }
            }

            $techCost = TechCost::updateOrCreate(['TechCostId' => $techCostId], $costData);
            $attributes['TechCostId'] = $techCostId ?? $techCost->TechCostId;
            // insert dynamic sttributes
            static::createTechCostAttributes($attributeKeys, $attributes, $techCostId, $item);

            if (!$techCostId) {
                TechCostItemTechLink::create(
                    [
                        'ClientId' => !$req->has('AssetDiscoverySoftwareFromCommand') &&
                            !$req->has('UI') ?
                            auth('api')->user()->userClientLink->ClientId :
                            $req->ClientId,
                        'ItemTechId' => $itemTechId,
                        'TechCostId' => $techCost->TechCostId
                    ]
                );
            }

            if ($techCost) {
                DB::commit();
                return true;
            }
            DB::rollBack();
            return false;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * insert cost dynamic attributes in techcostattribute table
     * @SuppressWarnings("php:S3776")
     */
    public static function createTechCostAttributes($attributeKeys, $attributes, $techCostId, $item)
    {
        try {
            //check if dynamic attributes exists in table or not
            $techCostDBAttribute = TechCostAttribute::where('TechCostId', $techCostId)
                ->pluck('CostTypeAttributeId')
                ->toArray();
            $costAttributes = DB::table('CostTypeAttributeLink')
                ->where(
                    'CostTypeId',
                    isset($attributes['OldCostTypeId']) &&
                        $attributes['OldCostTypeId']
                        ? $attributes['OldCostTypeId']
                        : null
                )
                ->where('Status', ACTIVE)
                ->where('CostTypeAttributeId', '<>', CostTypeAttribute::COST_CENTER)
                ->pluck('CostTypeAttributeId')->toArray();

            $allAttrs = preg_replace(
                '/^TECHDYNA_/',
                '',
                array_filter(
                    $attributeKeys,
                    fn($el) => str_starts_with($el, 'TECHDYNA_')
                )
            );

            // taking difference to check if old attributes can be logged
            $oldAttrs = array_diff($allAttrs, $costAttributes);

            // filter attribute Ids which are present in db not in request, insert these, update rest
            $attrs = array_filter($allAttrs, fn($el) => !in_array($el, $techCostDBAttribute));
            $costTypeAttribute = array();

            foreach ($attrs as $attr) {
                $costTypeAttr = CostTypeAttribute::find($attr);
                $data = array();
                $data['ClientId'] = !array_key_exists('AssetDiscoverySoftwareFromCommand', $attributes) ?
                    auth('api')->user()->userClientLink->ClientId :
                    $attributes['ClientId'];
                $data['TechCostId'] = $attributes['TechCostId'];
                $data['CostTypeAttributeId'] = $costTypeAttr->CostTypeAttributeId;
                $data['CostTypeAttributeValue'] = $attributes['TECHDYNA_' . $attr];
                array_push($costTypeAttribute, $data);
            }

            // log attribute if as added if it was previously added and later deleted, then added again
            foreach ($oldAttrs as $attr) {
                $costTypeAttr = CostTypeAttribute::find($attr);
                static::insertInLog(
                    $item->ItemTechId,
                    $costTypeAttr->CostTypeAttributeName . '$$Add',
                    $item->LifeCycleStatusId,
                    $item->Comment,
                    $item->UpdatedBy,
                    $item->UpdatedAt,
                    $attributes['TECHDYNA_' . $attr],
                    $attributes['TECHDYNA_' . $attr] ?? '',
                    null,
                    null
                );
            }

            if (count($costTypeAttribute) > 0) {
                TechCostAttribute::insert($costTypeAttribute);
            }

            if (
                isset($attributes['OldCostTypeId']) &&
                $attributes['OldCostTypeId'] &&
                $attributes['OldCostTypeId'] != $attributes['CostTypeId']
            ) {
                $oldCostAttributes = DB::table('CostTypeAttributeLink as ctl')
                    ->join('CostTypeAttribute as ct', 'ct.CostTypeAttributeId', 'ctl.CostTypeAttributeId')
                    ->where('CostTypeId', $attributes['OldCostTypeId'])
                    ->where('ctl.Status', ACTIVE)
                    ->where('ct.Status', ACTIVE)
                    ->where('ct.CostTypeAttributeId', '<>', CostTypeAttribute::COST_CENTER)
                    ->pluck('CostTypeAttributeName', 'ct.CostTypeAttributeId')->toArray();

                foreach ($oldCostAttributes as $oldAttrId => $oldAttributeName) {
                    if (!in_array($oldAttrId, $allAttrs)) {
                        $techCostAttr = TechCostAttribute::where([
                            'TechCostId' => $techCostId,
                            'CostTypeAttributeId' => $oldAttrId
                        ])->first();
                        TechCostAttribute::where([
                            'TechCostId' => $techCostId,
                            'CostTypeAttributeId' => $oldAttrId
                        ])->update(['CostTypeAttributeValue' => '']);
                        static::insertInLog(
                            $item->ItemTechId,
                            $oldAttributeName . self::DEL,
                            $item->LifeCycleStatusId,
                            $item->Comment,
                            $item->UpdatedBy,
                            $item->UpdatedAt,
                            $techCostAttr->CostTypeAttributeValue ?? '',
                            '',
                            null,
                            null
                        );
                    }
                }
            }

            foreach ($techCostDBAttribute as $attr) {
                $costTypeAttr = CostTypeAttribute::find($attr);
                if (in_array('TECHDYNA_' . $attr, array_keys($attributes))) {
                    $techCostAttr = TechCostAttribute::where([
                        'TechCostId' => $techCostId,
                        'CostTypeAttributeId' => $attr
                    ])->first();
                    if ($techCostAttr && $techCostAttr->CostTypeAttributeValue != $attributes['TECHDYNA_' . $attr]) {
                        static::insertInLog(
                            $item->ItemTechId,
                            $costTypeAttr->CostTypeAttributeName,
                            $item->LifeCycleStatusId,
                            $item->Comment,
                            $item->UpdatedBy,
                            $item->UpdatedAt,
                            $techCostAttr->CostAttributeValue,
                            $attributes['TECHDYNA_' . $attr] ?? '',
                            null,
                            null
                        );
                    }
                    $techCostAttr->update(['CostTypeAttributeValue' => $attributes['TECHDYNA_' . $attr]]);
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private static function saveAttachmentLogs($req, $user, $oldFiles, $newImages, $fileNames, $attr)
    {
        try {
            // delete images and create new list of images as old(which will not delete) + new(to be uploaded)
            if ($req->Type == UPDATE && isset($req->ItemTechDeleteDoc) && count($req->ItemTechDeleteDoc)) {
                static::insertInLog(
                    $req->ItemTechId,
                    'Attachment Removed',
                    $attr['LifeCycleStatusId'],
                    $attr['Comment'],
                    $user->UserId,
                    now(),
                    implode(',', $oldFiles),
                    $newImages,
                    null,
                    null
                );
            }
            // create entry in itemtechdocumentlink table if docs uploaded
            if (isset($req->ItemTechDocLink) && count($req->ItemTechDocLink)) {
                if ($req->Type == UPDATE) {
                    static::insertInLog(
                        $req->ItemTechId,
                        'New Attachment',
                        $attr['LifeCycleStatusId'],
                        $attr['Comment'],
                        $user->UserId,
                        now(),
                        implode(',', $oldFiles),
                        $newImages,
                        null,
                        null
                    );
                }
                DB::table('ItemTechDocumentLink')
                    ->insert($fileNames);
            }
        } catch (Exception $e) {
            Log::channel('process-item-tech-job')->info('Error Occured while processing item tech job in function saveAttachmentLogs', [
                'Object' => $req,
                'Error' => $e->getMessage(),
                'Timestamp' => now('UTC')
            ]);
        }
    }

    private static function handleContracts($req, $itemTechCreated, $getItemTechId, $isBulkUpload, $user)
    {
        try {
            $oldBrandId = $req->OldBrandId ?? null;
            $brand = CompanyBrand::where('BrandId', $req->BrandId)->first();
            $oldBrand = CompanyBrand::where('BrandId', $oldBrandId)->first();
            $locationTypeId = AddressBook::find($req->AddressBookId)->LocationTypeId;

            $manufacturerId = $brand->CompanyId;
            $oldManufacturerId = $req->Type === UPDATE ? $oldBrand->CompanyId : null;

            $contractIds = self::getContractIds($req, $locationTypeId, $oldManufacturerId, $manufacturerId);

            foreach ($contractIds as $contractId) {
                $contract = Contract::find($contractId);
                if ($contract->IsDynamic) {
                    self::handleDynamicContract($req, $contract, $itemTechCreated, $getItemTechId, $isBulkUpload, $user);
                }
            }

            if ($req->Type === UPDATE) {
                self::updateStaticContracts($req, $locationTypeId);
            }
        } catch (Exception $e) {
            Log::channel('process-item-tech-job')->info('Error Occured while processing item tech job in function handleContracts', [
                'Object' => $req,
                'Error' => $e->getMessage(),
                'Timestamp' => now('UTC')
            ]);
        }
    }

    private static function getContractIds($req, $locationTypeId, $oldManufacturerId, $manufacturerId)
    {
        $contractLocationIds = DB::table('ContractLocation')
            ->where('LocationTypeId', $locationTypeId)
            ->pluck('ContractId')->toArray();

        $contractBrandIds = DB::table('ContractBrand')
            ->where('BrandId', $req->OldBrandId)
            ->pluck('ContractId')->toArray();

        $commonContractIds = array_intersect($contractLocationIds, $contractBrandIds);

        $manufactContract = Contract::where([
            'ContractTypeId' => 1,
            'CompanyIdTo' => $oldManufacturerId ?? $manufacturerId
        ])->whereIn('ContractId', $commonContractIds)
            ->pluck('ContractId')->toArray();

        $supplierContract = Contract::where([
            'ContractTypeId' => 3,
            'CompanyIdTo' => $req->SupplierId
        ])->whereIn('ContractId', $contractLocationIds)
            ->pluck('ContractId')->toArray();

        $sPartnerContract = Contract::where([
            'ContractTypeId' => 2,
            'CompanyIdTo' => $req->SupportPartnerId
        ])->whereIn('ContractId', $contractLocationIds)
            ->pluck('ContractId')->toArray();

        return array_merge($manufactContract, $supplierContract, $sPartnerContract);
    }

    private static function handleDynamicContract($req, $contract, $itemTechCreated, $getItemTechId, $isBulkUpload, $user)
    {
        $subs = Subscription::where('ClientId', $contract->ClientIdTo)->first();

        if ($subs) {
            $assets = ($subs->planSlot->MaxAssets ?? 0) + $subs->plan->MaxAssets;
            $assetsShared = self::getSharedAssets($contract);

            if ($assetsShared < $assets) {
                self::activateContractItemTech($req, $contract, $itemTechCreated, $isBulkUpload, $getItemTechId, $user);
            } else {
                self::deactivateContractItemTech($req, $contract, $itemTechCreated);
            }
        } else {
            self::activateContractItemTech($req, $contract, $itemTechCreated, $isBulkUpload, $getItemTechId, $user);
        }
    }

    private static function getSharedAssets($contract)
    {
        $companyId = CompanyClientLink::where('ClientId', $contract->ClientIdTo)->first()->CompanyId;

        $activeContracts = Contract::where('CompanyIdTo', $companyId)
            ->whereIn('ContractStatusId', [
                Contract::contractStatus('Accept'),
                Contract::contractStatus('Reactivate')
            ])->pluck('ContractId')->toArray();

        return DB::table('ContractItemTech')
            ->whereIn('ContractId', $activeContracts)
            ->where('ContractItemTechStatus', 1)
            ->count();
    }

    private static function activateContractItemTech($req, $contract, $itemTechCreated, $isBulkUpload, $getItemTechId, $user)
    {
        ContractItemTech::updateOrCreate(
            [
                'ContractId' => $contract->ContractId,
                'ItemTechId' => $req->Type !== UPDATE ? $itemTechCreated->ItemTechId : $req->ItemTechId
            ],
            [
                'ContractItemTechStatus' => ContractItemTech::ACTIVE
            ]
        );

        if (!$isBulkUpload) {
            GetMemberAndPartnerForSharedAssets::dispatch(
                $req->has('AssetDiscoverySoftwareFromCommand') || isset($req->UI)
                    ? $req->UserId
                    : $user->UserId,
                $contract->ClientIdTo,
                $getItemTechId
            );
        }
    }

    private static function deactivateContractItemTech($req, $contract, $itemTechCreated)
    {
        ContractItemTech::updateOrCreate(
            [
                'ContractId' => $contract->ContractId,
                'ItemTechId' => $req->Type !== UPDATE ? $itemTechCreated->ItemTechId : $req->ItemTechId
            ],
            [
                'ContractItemTechStatus' => ContractItemTech::INACTIVE
            ]
        );
    }

    private static function updateStaticContracts($req, $locationTypeId)
    {
        $contractLocations = ContractLocation::where('LocationTypeId', $locationTypeId)
            ->pluck('ContractId')->toArray();

        $staticContracts = ContractItemTech::join('Contract as c', 'c.ContractId', '=', 'ContractItemTech.ContractId')
            ->join('ContractLocation as cl', 'cl.ContractId', '=', 'c.ContractId')
            ->where('ItemTechId', $req->ItemTechId)
            ->where('ContractStatusId', Contract::ACTIVE)
            ->where('IsDynamic', Contract::STATIC)
            ->whereNotIn('c.ContractId', $contractLocations)
            ->distinct()
            ->selectRaw('c.ContractId, ' . $locationTypeId . ' as LocationTypeId')->get()->toArray();

        ContractLocation::insert($staticContracts);
    }

    private static function handleItemTechHierarchy($req, $itemTechCreated, $userClientLink)
    {
        try {
            $clientId = $userClientLink['ClientId'];
            $userId = $userClientLink['User']->UserId;

            // insert current created tech in itemtechhierarchy as child with no parent
            DB::table('ItemTechHierarchy')
                ->insert(['ItemTechChildId' => $itemTechCreated->ItemTechId, 'ClientId' => $clientId,'CreatedBy' => $userId, 'UpdatedBy' => $userId]);

            $parent = DB::table('ItemTech')
                ->where(
                    'ItemTechId',
                    isset($req->ItemTechParentId) ?
                        $req->ItemTechParentId :
                        $itemTechCreated->ItemTechId
                )->first();
            // if ItemTechParentId exists then parent exists of current tech
            /**
             * @SuppressWarnings("php:S126")
             */
            if (isset($req->ItemTechParentId)) {
                DB::table('ItemTechHierarchy')
                    ->insert([
                        'ItemTechChildId' => $itemTechCreated->ItemTechId,
                        'ItemTechParentId' => $req->ItemTechParentId,
                        'ClientId' => $clientId,
                        'CreatedBy' => $userId,
                        'UpdatedBy' => $userId
                    ]);
                static::insertInLog(
                    $itemTechCreated->ItemTechId,
                    'New Parent',
                    $itemTechCreated->LifeCycleStatusId,
                    $itemTechCreated->Comment,
                    $itemTechCreated->UpdatedBy,
                    $itemTechCreated->UpdatedAt,
                    '',
                    ItemTechLog::setValue('Components', $parent->BrandProductId),
                    null,
                    null,
                    1
                );
                static::insertInLog(
                    $req->ItemTechParentId,
                    'New Component',
                    $parent->LifeCycleStatusId,
                    $parent->Comment,
                    $parent->UpdatedBy,
                    $parent->UpdatedAt,
                    '',
                    ItemTechLog::setValue('Components', $itemTechCreated->BrandProductId),
                    null,
                    null,
                    1
                );
            } elseif (isset($req->ParentToBeCreated)) {
                DB::table('ItemTechHierarchy')
                    ->insert([
                        'ItemTechChildId' => $req->ItemTechId,
                        'ItemTechParentId' => $itemTechCreated->ItemTechId,
                        'ClientId' => $clientId
                    ]);
                static::insertInLog(
                    $itemTechCreated->ItemTechId,
                    'New Component',
                    $itemTechCreated->LifeCycleStatusId,
                    $itemTechCreated->Comment,
                    $itemTechCreated->UpdatedBy,
                    $itemTechCreated->UpdatedAt,
                    '',
                    ItemTechLog::setValue('Components', $parent->BrandProductId),
                    null,
                    null,
                    1
                );
                static::insertInLog(
                    $parent->ItemTechId,
                    'New Parent',
                    $parent->LifeCycleStatusId,
                    $parent->Comment,
                    $parent->UpdatedBy,
                    $parent->UpdatedAt,
                    '',
                    ItemTechLog::setValue('Components', $itemTechCreated->BrandProductId),
                    null,
                    null,
                    1
                );
            }
        } catch (Exception $e) {
            Log::channel('process-item-tech-job')->info('Error creating Hierarchy', [
                'Object' => $req,
                'Error' => $e,
                'Timestamp' => now('UTC')
            ]);
        }
    }

    private static function sendTechAlert($req, $userClientDetails, $itemTechCreated, $itemAssigned, $locationChange)
    {
        $assignedUserDetails = self::getAssignedUserDetails($itemAssigned);

        $user = $userClientDetails['User'];
        $clientId = $userClientDetails['ClientId'];

        if ($req->Type !== UPDATE) {
            self::createTechAlert($req, $itemTechCreated, $user, $clientId, $assignedUserDetails);
        } else {
            self::updateTechAlert($req, $itemAssigned, $user, $clientId, $locationChange, $assignedUserDetails);
        }
    }

    private static function getAssignedUserDetails($itemAssigned)
    {
        $assignedUser = User::find($itemAssigned->UserId);
        $assignedMemberClientId = null;

        if ($assignedUser) {
            $assignedMemberClientId = UserClientLink::where('UserId', $itemAssigned->UserId)->first()->ClientId;
        }

        return [
            'assignedUser' => $assignedUser,
            'assignedMemberClientId' => $assignedMemberClientId
        ];
    }

    private static function createTechAlert($req, $itemTechCreated, $user, $clientId, $assignedUserDetails)
    {
        static::techAlert(
            $req->BrandProductId,
            $assignedUserDetails['assignedMemberClientId'],
            $assignedUserDetails['assignedUser'] ? $assignedUserDetails['assignedUser']->UserId : null,
            'Create',
            $itemTechCreated->ItemTechId,
            $user->UserId,
            $clientId,
            !$req->has('AssetDiscoverySoftwareFromCommand'),
            null
        );
    }

    /**
     * insert item in alert if added or updated
     */
    public static function techAlert(...$params)
    {
        try {
            TechAlert::dispatch($params[0], $params[1], $params[2], $params[3], $params[4], $params[5], $params[6], $params[7], $params[8])->delay(now()->addSeconds(5));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private static function updateTechAlert($req, $itemAssigned, $user, $clientId, $locationChange, $assignedUserDetails)
    {
        if ($locationChange) {
            static::techAlert(
                $req->BrandProductId,
                $assignedUserDetails['assignedMemberClientId'],
                $itemAssigned->UserId,
                UPDATE_LOCATION,
                $req->ItemTechId,
                $user->UserId,
                $clientId,
                !$req->has('AssetDiscoverySoftwareFromCommand'),
                'Location'
            );
        } else {
            static::techAlert(
                $req->BrandProductId,
                $assignedUserDetails['assignedMemberClientId'],
                $assignedUserDetails['assignedUser'] ? $assignedUserDetails['assignedUser']->UserId : null,
                UPDATE,
                $req->ItemTechId,
                $user->UserId,
                $clientId,
                !$req->has('AssetDiscoverySoftwareFromCommand'),
                null
            );
        }
    }

    private static function updateRedisChart($clientId)
    {
        $clients = Contract::where('ClientIdFrom', $clientId)
            ->whereIn(
                'ContractStatusId',
                [
                    Contract::ACCEPTED,
                    Contract::ACTIVE,
                    Contract::REACTIVATED
                ]
            )
            ->pluck('ClientIdTo')->toArray();
        Redis::set('updateTechChart: ' . $clientId, json_encode($clients));
        Redis::set('updateSharedTechChart: ' . $clientId, json_encode($clients));
        AssetTriggerJob::dispatch($clientId);
    }

    private static function sendPusherAlert($req, $itemTechCreated, $user)
    {
        $assetId =  ItemTech::where(
            'ItemtechId',
            $req->Type != UPDATE
                ? $itemTechCreated->ItemTechId
                : $req->ItemTechId
        )->first();
        if (!$req->has('AssetDiscoverySoftwareFromCommand') && !isset($req->BulkImport)) {
            $eventData = [
                'ItemTechId' => $req->Type != UPDATE ? $itemTechCreated->ItemTechId : $req->ItemTechId,
                'ID' => $req->Id ?? null,
                'AssetId' => $req->Type != UPDATE ? $assetId->AssetId : $req->AssetId,
                'Entity' => $req->Entity
            ];
            self::sendCreateItemTechEvent($eventData, $user);
        }
    }

    public static function sendAssetLimitAlert($req, $clientId, $user)
    {
        $assetLimitNotification = ClientAlertConfig::where(
            'ClientId',
            $clientId
        )->first('AssetLimitNotification');

        /* If the AssetLimitNotification column is empty,
                it means that the client has disabled notifications for certain asset limit.*/
        if ($assetLimitNotification && $assetLimitNotification['AssetLimitNotification']) {
            $assetsInfo = self::getTechCount($req, $user);
            $technologyCount = $assetsInfo['TechnologyCount'];
            $maxAssets = $assetsInfo['MaxAssets'];

            // Calculate the percentage of technology utilization
            $percentageOfTechnologyUsed = ($technologyCount / $maxAssets) * 100;
            $percentageOfTechnologyUsed = (int)$percentageOfTechnologyUsed;

            // Check if the usage percentage exceeds the asset limit notification threshold
            $limitValue = (int)$assetLimitNotification['AssetLimitNotification'];
            if ($percentageOfTechnologyUsed == $limitValue) {
                AssetLimitNotification::dispatch($clientId, $limitValue);
            }
        }
    }

    private static function sendCreateItemTechEvent($data, $user)
    {
        try {
            ExportFiles::dispatch(
                TECH_ADDED,
                [],
                $user,
                TECH_ADDED,
                $user->UserId,
                $data
            );
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * get current assets count and created assets count
     */
    public static function getTechCount($req, $user)
    {
        try {
            $userClientLink = !$req->has('AssetDiscoverySoftwareFromCommand')
                && !$req->has('UI') ?
                $user->userClientLink :
                UserClientLink::with(['userClient', 'subscription'])
                ->where('UserId', $req->UserId)->first();

            $clientId = $userClientLink->ClientId;
            $subscription = $userClientLink->subscription;
            // optimization on query
            if ($userClientLink->userClient->RoleId != ClientRole::ENDUSER) {
                $contractIds = Contract::whereIn(
                    'ContractStatusId',
                    [
                        Contract::ACCEPTED,
                        Contract::REACTIVATED,
                        Contract::ACTIVE
                    ]
                )
                    ->where('ClientIdFrom', $clientId)->orWhere('ClientIdTo', $clientId)
                    ->distinct()
                    ->pluck('ContractId')->toArray();
                //users who chose me as partner
                $inactiveCount = DB::table('ContractItemTech')
                    ->whereIn('ContractId', $contractIds)
                    ->whereIn('ContractItemTechStatus', [2, 4])
                    ->count();


                $itemIds = DB::table('ContractItemTech')
                    ->where('ContractItemTechStatus', 1)
                    ->whereIn('ContractId', array_keys($contractIds))
                    ->pluck('ItemTechId')->toArray();
                $totalCreatedAssets = DB::table('v_ItemTech')->whereIn('ItemTechId', $itemIds)
                    ->join('ItemTechHierarchy as ith', 'ith.ItemTechChildId', '=', 'v_ItemTech.ItemTechId')
                    ->whereNull('ith.ItemTechParentId')
                    ->where('v_ItemTech.ItemTechStatus', '<>', 'Deleted')
                    ->count();
            } else {
                $inactiveCount = ItemTech::where('ItemTechStatus', ItemTech::INACTIVE)
                    ->where('ClientId', $clientId)
                    ->count();
                $totalCreatedAssets = DB::table('ItemTech')->where('ClientId', $userClientLink->ClientId)
                    ->where('ItemTechStatus', ACTIVE)
                    ->count();
            }
            $subscriber = false;
            $userRoleId = UserRoleLink::where('UserId', $userClientLink->UserId)
                ->first('RoleId');
            if (
                $userRoleId->RoleId == UserRole::ENDUSERSUBSCRIBER ||
                $userRoleId->RoleId == UserRole::SUPPLIERSUBSCRIBER ||
                $userRoleId->RoleId == UserRole::MANUSUBSCRIBER ||
                $userRoleId->RoleId == UserRole::SUPPORTSUBSCRIBER
            ) {
                $subscriber = true;
            }
            return [
                'Subscriber' => $subscriber,
                'TechnologyCount' => $totalCreatedAssets,
                'MaxAssets' => $subscription ? $subscription->MaxAssets : 0, // current assets
                'InactiveCount' => $inactiveCount
            ];
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    // ! Fix it later need to remove the service call in trait
    public static function getNewlyAddedTechAttribute($techtypeId, $techGroupId , $itemTechId)
    {
        try {
            $technology = new Technology();

            $techTypeName = DB::table('TechTypes')
                ->where('TechTypesId', $techtypeId)
                ->first()->TechType;

            $techGroupName = DB::table('TechGroup')
                ->where('TechGroupId', $techGroupId)
                ->first()->GroupName;
                $request = (object)[
                    'TechType' => $techTypeName,
                    'GroupName' => $techGroupName,
                ];

            $deafultAttributes = $technology->getProductAttributes($request)->pluck('TechAttributeId')->toArray();

            $itemTechAttriutes = ItemTechAttributes::where(
                'ItemTechId', $itemTechId
            )->pluck('AttributeId')->toArray();

            return array_diff($deafultAttributes, $itemTechAttriutes);
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
}
