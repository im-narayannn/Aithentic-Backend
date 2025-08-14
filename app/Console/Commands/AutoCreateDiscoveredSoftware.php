<?php

namespace App\Console\Commands;

use App\Models\Alerts\Alert;
use App\Models\Contract\Contract;
use App\Models\OCS\MissingSoftwarePipelineAssetsLogsModel;
use App\Models\Technology\ItemTech;
use App\Models\User\UserRole;
use App\Services\Traits\v8\AlertTrait;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use App\Models\Technology\ItemTechHierarchy;
class AutoCreateDiscoveredSoftware extends Command {
    use AlertTrait;
    /**
     * Product Version
     */
    protected $productVersionId = 15;

    /**
     * hardware source
     */
    protected $hardwareSourceId = 1;

    /**
     * software source
     */
    protected $softwareSourceId = 4;

    /**
     * max retries
     */
    protected $maxRetries = 6;

    /**
     * current retry count
     */
    protected $currentRetries = 0;

    /**
     * created asset ItemTechIds
     */
    protected $itemTechIds = [];

    /**
     * sql batch placeholder
     */
    protected $batch = 500;

    /**
     * Redis placeholder
     */
    protected $redisSoftwareKey = 'softwaresProcessing';

    /**
     * product version
     */
    protected $productVersion = 'Product Version';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:auto-create-discovered-software';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create discovered software automatically.';

    protected $aadUserId;
    protected $aadFirstName;
    protected $aadLastName;

    protected $apiDbName;

    public function __construct() {
        parent::__construct();
        $details = getAutomationUserDetails();
        if ($details && property_exists($details, 'UserId')) {
            $this->aadUserId = $details->UserId;
            $this->aadFirstName = $details->FirstName;
            $this->aadLastName = $details->LastName;
        }
        $this->apiDbName = config('database.connections.mysql.database');
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle() {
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
            $addedHardwares = DB::table('MatchedAssets as ma')
                ->where('DataSourceId', $this->hardwareSourceId)
                ->where('MatchedAssetsStatus', ACTIVE)
                ->distinct()
                ->selectRaw('
                    ma.ClientId,
                    ma.EntityId,
                    ma.ItemTechId
                ')->get()->groupBy(['ClientId','EntityId']);
            
            Log::channel('auto-create-software')->info('Methodname:handle');
            Log::channel('auto-create-software')->info('Hardwares:'.json_encode($addedHardwares));
            $this->softwaresForAddedHardware($addedHardwares);
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->error(json_encode([$e->getMessage(), 'handle method caught this exception', $e->getLine()]));
        }
    }

    /**
     * @SuppressWarnings("php:S3776","php:S134")
     */
    private function softwaresForAddedHardware($addedHardwares) {
        try {
            Log::channel('auto-create-software')->info('Methodname:softwareforaddedhardware');
            $softwaresProcessing = Redis::get($this->redisSoftwareKey);

            if($softwaresProcessing) {
                Log::channel('auto-create-software')->info('Softwares being processed');
                return false;
            }
            
            Redis::set($this->redisSoftwareKey, true);
            foreach($addedHardwares as $clientId => $hardwares) {
                $defaults = DB::table('ClientDefaultBehaviour')->where('ClientId', $clientId)->first();
                Log::channel('auto-create-software')->info('Defaults and clientid:'.json_encode($defaults));
                foreach ($hardwares as $hardwareId => $addedHardware) {
                    Log::channel('auto-create-software')->info('Hardware picked:'.$hardwareId);
                    $maxAssetId = ItemTech::where('ClientId', $clientId)
                    ->where('AssetId', 'like', "{$clientId}-%")
                    ->selectRaw("MAX(
                        CAST(
                            CASE
                                WHEN SUBSTRING_INDEX(AssetId, '-', -1) REGEXP '^[0-9]+$'
                                THEN SUBSTRING_INDEX(AssetId, '-', -1)
                                ELSE '0'
                            END AS UNSIGNED)
                        ) AS MaxAssetId")
                    ->first()->MaxAssetId;

                    Log::channel('auto-create-software')->info('Max assetId:'.$maxAssetId);

                    if ($defaults && $defaults->AutomaticDiscoveredAssets) {
                        $this->currentRetries = 0; // set retries count to 0 for each new hardware
                        $this->createMatchDiscoveredSoftware(
                            $clientId,
                            $addedHardware->pluck('ItemTechId')->toArray(),
                            $defaults,
                            $hardwareId,
                            $maxAssetId + 100
                        );
                    }
                }
            }
            Redis::set($this->redisSoftwareKey, false);
            Log::channel('auto-create-software')->info('softwareforaddedhardware method completed');
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->error(json_encode([$e->getMessage(), 'softwareforaddedhardware method caught this exception', $e->getLine()]));
        }
    }

    /**
     * @SuppressWarnings("php:S3776")
     */
    private function bulkInsert($itemTechs, $techAttributes, $others, $clientId, $defaults) {
        try {
            Log::channel('auto-create-software')->info('Methodname:bulkInsert');
            $this->itemTechIds = [];
            $techExists = DB::table('ItemTech as a1')
                    ->where('a1.ClientId', $clientId)
                    ->whereIn('a1.AssetId', array_column($itemTechs, 'AssetId'))
                    ->where('ItemTechStatus', ItemTech::ACTIVE)
                    ->first();

            Log::channel('auto-create-software')->info('Tech exists:'.json_encode($techExists));
            
            $totalCreatedAssets = DB::table('ItemTech')->where('ClientId', $clientId)
                    ->where('ItemTechStatus', ACTIVE)
                    ->count();

            Log::channel('auto-create-software')->info('Total created assets:ClientId:'.$clientId.':Count:'.$totalCreatedAssets);

            $subscription = DB::table('Subscription')->where('ClientId', $clientId)->first();
            Log::channel('auto-create-software')->info('Assets to be created:ClientId:'.$clientId.':Count:'.count($itemTechs).':MaxAssets:'.json_encode($subscription));

            if($subscription && count($itemTechs) + $totalCreatedAssets <= $subscription->MaxAssets) {
                DB::transaction(function() use ($itemTechs, $clientId, $techAttributes, $others, $defaults) {
                    $itemTechsBatch = array_chunk($itemTechs, $this->batch);
                    foreach($itemTechsBatch as $batch) {
                        DB::table('ItemTech')->insert($batch);
                    }

                    $itemTechIds = DB::table('ItemTech')
                        ->whereIn('Comment', array_column($itemTechs, 'Comment'))
                        ->pluck('ItemTechId', 'Comment')->toArray();

                    $assetIds = DB::table('ItemTech')
                        ->whereIn('Comment', array_column($itemTechs, 'Comment'))
                        ->pluck('AssetId', 'Comment')->toArray();
                    
                    $techCostLinkArray = [];
                    foreach($itemTechIds as $comment => $itemTechId) {
                        Log::info($comment);

                        /**
                         * push itemtechids into array to later create QRs
                         */
                        array_push($this->itemTechIds, $itemTechId);
                        
                        $techCost['ActualPaymentCurrencyID'] = 1;
                        $techCost['BudgetCurrencyID'] = 1;
                        $techCost['ClientId'] = $clientId;

                        $techCostId = DB::table('TechCost')->insertGetId($techCost);

                        array_push($techCostLinkArray, DB::table('TechCostItemTechLink')->insertGetId([
                            'ClientId' => $clientId,
                            'ItemTechId' => $itemTechId,
                            'TechCostId' => $techCostId
                        ]));
                    }

                    $techAttributes = array_map(function($techAttribute) use ($itemTechIds) {
                        $techAttribute['ItemTechId'] = $itemTechIds[$techAttribute['AssetId']];
                        unset($techAttribute['AssetId']);
                        return $techAttribute;
                    }, $techAttributes);

                    $techAttributesBatch = array_chunk($techAttributes, $this->batch);
                    foreach($techAttributesBatch as $attrBatch) {
                        DB::table('ItemTechAttributes')->insert($attrBatch);
                    }

                    $matchedAssetsArray = [];
                    foreach($others as $otherInfo) {
                        $matchedAssets = [];
                        $matchedAssets['ClientId'] = $clientId;
                        $matchedAssets['ItemTechId'] = $itemTechIds[$otherInfo['AssetId']];
                        $matchedAssets['EntityId'] = $otherInfo['SoftwareId'];
                        $matchedAssets['DataSourceId'] = $otherInfo['SourceId'];
                        $matchedAssets['MatchType'] = $otherInfo['MatchType'];
                        $matchedAssets['CreatedBy'] = $this->aadUserId;
                        $matchedAssets['UpdatedBy'] = $this->aadUserId;

                        array_push($matchedAssetsArray, $matchedAssets);
                    }

                    $matchBatches = array_chunk($matchedAssetsArray, $this->batch);
                    foreach($matchBatches as $matchBatch) {
                        DB::table('MatchedAssets')->insert($matchBatch);
                    }

                    $hierarchyArray = [];
                    $childLogArray = [];
                    $parentLogArray = [];
                    foreach($others as $otherInfo) {
                        $hierarchy = [];
                        $hierarchy['ItemTechParentId'] = null;
                        $hierarchy['ItemTechChildId'] = $itemTechIds[$otherInfo['AssetId']];
                        $hierarchy['ClientId'] = $clientId;
                        $hierarchy['CreatedBy'] = $this->aadUserId;
                        $hierarchy['UpdatedBy'] = $this->aadUserId;
                        array_push($hierarchyArray, $hierarchy);

                        foreach($otherInfo['Assets'] as $parentItemTechId => $parentAssetId) {
                            $hierarchy = [];
                            $hierarchy['ItemTechParentId'] = $parentItemTechId;
                            $hierarchy['ItemTechChildId'] = $itemTechIds[$otherInfo['AssetId']];
                            $hierarchy['ClientId'] = $clientId;
                            $hierarchy['CreatedBy'] = $this->aadUserId;
                            $hierarchy['UpdatedBy'] = $this->aadUserId;

                            $this->prepareChildAndParentAssetLog(
                                $clientId,
                                $parentAssetId,
                                $parentItemTechId,
                                $itemTechIds[$otherInfo['AssetId']],
                                $assetIds[$otherInfo['AssetId']],
                                $parentLogArray,
                                $childLogArray,
                                'Added'
                            );

                            array_push($hierarchyArray, $hierarchy);
                        }
                    }

                    $hierarchyBatches = array_chunk($hierarchyArray, $this->batch);
                
                    foreach($hierarchyBatches as $hierarchyBatch) {
                        DB::table('ItemTechHierarchy')->insert($hierarchyBatch);
                    }

                    $parentLogBatches = array_chunk($parentLogArray, $this->batch);
                    foreach($parentLogBatches as $parentBatch) {
                        DB::table('ItemTechLog')->insert($parentBatch);
                    }

                    $childLogBatches = array_chunk($childLogArray, $this->batch);
                    foreach($childLogBatches as $childBatch) {
                        DB::table('ItemTechLog')->insert($childBatch);
                    }
                    DB::table('ItemTech')
                        ->whereIn('ItemTechId', $itemTechIds)
                        ->update(['Comment' => __('message.asset_from_aad', ['name' => 'created'])]);

                    $this->sendAlert($itemTechIds, $clientId, $defaults);
                });
            } else {
                Log::channel('auto-create-software')->warning('Subscription limit exceeded');
            }
            Log::channel('auto-create-software')->info('bulk insert method completed');
        } catch (QueryException $e) {
            Log::channel('auto-create-software')->error(json_encode(['query exception occurred', $e->getMessage()]));
            throw new QueryException($e->connectionName, $e->getSql(), $e->getBindings(), $e->getPrevious());
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->error(json_encode([$e->getMessage(), 'bulkInsert method caught this exception', $e->getLine()]));
        }
    }

    /**
     * @SuppressWarnings("php:S3776")
     * @SuppressWarnings("php:S1067")
     */
    private function sendAlert($itemTechIds, $clientId, $defaults) {
        try {
            Log::channel('auto-create-software')->info('Methodname:sendAlert');
            $itemTechIds = array_values($itemTechIds);
            $contractIds = $this->getAlertContractIds($itemTechIds);
            $partnerClientIds = $this->getAlertPartnerClientIds($contractIds, $clientId);
            $partnerUsers = $this->getAlertUsersSoftware($partnerClientIds);
            $loggedInUsers = $this->getAlertUsersSoftware([$clientId]);
            $assignedId = $defaults->ItemAssignedId;

            $template = DB::table('AlertTemplate')
                        ->where('AlertTemplateId', Alert::ITEM_ADDED)
                        ->first()->TemplateDesc;
            
            $assetIds = DB::table('ItemTech')
                ->whereIn('ItemTechId', $itemTechIds)
                ->select('AssetId', 'ItemTechId')->get();

            $alerts = [];
            foreach ($partnerUsers as $user) {
                /**
                 * @SuppressWarnings("php:S1067")
                 */
                if ((($user->RoleId === UserRole::ASSET_USER &&
                    isset($assignedId) && $assignedId === $user->UserId) ||
                    $user->RoleId !== UserRole::ASSET_USER) && $user->Access) {
                        foreach($assetIds as $asset) {
                            array_push($alerts, [
                                'ClientId' => $clientId,
                                'UserId' => $user->UserId,
                                'AlertSourceTypeId' => Alert::ITEM_ADDED ,
                                'AlertType' => 'Change',
                                'EntityId' => $asset->ItemTechId,
                                'Content' => str_replace(
                                                [
                                                    '<Id>',
                                                    USER
                                                ],
                                                [
                                                    $asset->AssetId,
                                                    $this->aadFirstName . ' ' . $this->aadLastName
                                                ],
                                                $template
                                            ),
                                'CreatedAt' => Carbon::now('UTC'),
                                'UpdatedAt' => Carbon::now('UTC')
                            ]);
                        }
                    }
            }

            foreach ($loggedInUsers as $user) {
                if ((($user->RoleId === UserRole::ASSET_USER && $assignedId === $user->UserId) ||
                    $user->RoleId !== UserRole::ASSET_USER) && $user->Access) {
                        Log::info($user->UserId);
                        foreach($assetIds as $asset) {
                            array_push($alerts, [
                                'ClientId' => $clientId,
                                'UserId' => $user->UserId,
                                'AlertSourceTypeId' => Alert::ITEM_ADDED ,
                                'AlertType' => 'Change',
                                'EntityId' => $asset->ItemTechId,
                                'Content' => str_replace(
                                                [
                                                    '<Id>',
                                                    USER
                                                ],
                                                [
                                                    $asset->AssetId,
                                                    $this->aadFirstName . ' ' . $this->aadLastName
                                                ],
                                                $template
                                            ),
                                'CreatedAt' => Carbon::now('UTC'),
                                'UpdatedAt' => Carbon::now('UTC')
                            ]);
                        }
                    }
            }

            $alerts = array_chunk($alerts, 500);
            foreach($alerts as $alertChunk) {
                DB::table('Alert')->insert($alertChunk);
            }
            Log::channel('auto-create-software')->info('alerts method completed');
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->error(json_encode([$e->getMessage(), 'sendalert method caught this exception', $e->getLine()]));
        }
    }

    /**
     * @SuppressWarnings("php:S138")
     * @SuppressWarnings("php:S3776")
     */
    private function createMatchDiscoveredSoftware(
        $clientId,
        $assets,
        $defaults,
        $hardwareId,
        $maxAssetId
    ) {
        try {
            $this->currentRetries++;
            Log::channel('auto-create-software')->info('Methodname:createMatchDiscoveredSoftware');
            
            $this->logMissingSoftwarePipelineAssets($clientId, $hardwareId);

            $data = $this->getSoftwareWithBrandProductMasterQuery('join', $clientId, $hardwareId)
                ->join($this->apiDbName.'.Brand as a3', 'a3.BrandId', 'a2.BrandId')
                ->join($this->apiDbName.'.LifeCycleStatus as a8', function($q) {
                    $q->on('a8.TechTypesId', 'a2.TechTypesId')
                        ->where('LifeCycleStatusName', ACTIVE);
                })
                ->leftJoin($this->apiDbName.'.ItemTech as a4', function($q) use ($clientId){
                    $q->on('a4.BrandProductId', 'a2.BrandProductId')
                        ->where('a4.ClientId', $clientId)
                        ->where('a4.ItemTechStatus', ItemTech::ACTIVE);
                })
                ->leftJoin($this->apiDbName.'.ItemTechAttributes as a5', function($q) {
                    $q->on('a4.ItemTechId', 'a5.ItemTechId')
                        ->where(fn($q) => $q->whereColumn('a5.TechAttributeValue', 'sv.Version')
                                            ->where('a5.AttributeId', $this->productVersionId));
                })
                ->leftJoin($this->apiDbName.'.ItemTechAttributes as a10', function($q) {
                    $q->on('a4.ItemTechId', 'a10.ItemTechId')
                            ->where('a10.AttributeId', $this->productVersionId);
                })
                ->leftJoin($this->apiDbName.'.MatchedAssets as a7', function($q) {
                    $q->on('a7.EntityId', 'sl.ID')
                        ->on('a7.ItemTechId', 'a4.ItemTechId')
                        ->where('a7.DataSourceId', $this->softwareSourceId)
                        ->where('a7.MatchedAssetsStatus', ACTIVE);
                })
                ->leftJoin($this->apiDbName.'.MatchedAssets as a9', function($q) {
                    $q->on('a9.EntityId', 'sl.ID')
                        ->where('a9.DataSourceId', $this->softwareSourceId)
                        ->where('a9.MatchedAssetsStatus', ACTIVE);
                })
                ->leftJoin($this->apiDbName.'.TechAttributes as a6', function($q) {
                    $q->on('a6.TechAttributesId', 'a5.AttributeId')
                        ->where('a6.AttributeName', $this->productVersion);
                })
                ->where('s.HARDWARE_ID', $hardwareId)
                ->selectRaw('
                    s.HARDWARE_ID,
                    MAX(sl.ID) as ID,
                    sv.VERSION as VERSION,
                    a2.ProductId,
                    (case when a5.TechAttributeValue is null and a7.MatchType is not null then "unlink&create"
                        when a9.EntityId is null and a5.TechAttributeValue is null and a7.MatchType is null then "create"
                        when a5.TechAttributeValue is not null and a7.MatchType is null then "link"
                        END) as CreatedVersion,
                    max(a4.ItemTechId) as ItemTechId,
                    a3.BrandName,
                    ifnull(max(a7.MatchType), "unmatched") as MATCH_TYPE,
                    a2.BrandId,
                    a2.BrandProductId,
                    a2.TechTypesId,
                    a2.TechGroupId,
                    a8.LifeCycleStatusId,
                    a7.ItemTechId as MatchedItemTechId,
                    Max(a4.AssetId) as AssetId
                ')
                ->groupByRaw('1,3,4,5,7,9,10,11,12,13,14')->get()->groupBy(['BrandName', 'ProductId']);

            $assets = DB::table('ItemTech')->whereIn('ItemTechId', $assets)->pluck('AssetId', 'ItemTechId')->toArray();

            $classification = $this->softwaresClassification($data);
            $softwaresWithSameVersionUnmatched = $classification[1];
            $softwaresWithoutSameVersion = $classification[2];
            $newSoftwares = $classification[3];

            $newSoftwares = array_merge($newSoftwares, $softwaresWithoutSameVersion);

            if(count($softwaresWithoutSameVersion) || count($softwaresWithSameVersionUnmatched)) {
                $newSoftwares = array_filter($newSoftwares, function($elem) use ($softwaresWithSameVersionUnmatched) {
                    foreach($softwaresWithSameVersionUnmatched as $software) {
                        if($elem->BrandName == $software->BrandName &&
                            $elem->ProductId == $software->ProductId &&
                            $elem->VERSION == $software->VERSION) {
                                return false;
                        }
                    }
                    return true;
                });
            }
            $this->matchAssets($softwaresWithSameVersionUnmatched, $assets, $clientId);
            $newSoftwaresArray = [];
            $newSoftwaresVersionArray = [];
            $newSoftwaresHierarchy = [];
            foreach($newSoftwares as $index => $software) {
                array_push($newSoftwaresArray, [
                    'ClientId' => $clientId,
                    'BrandProductId' => $software->BrandProductId,
                    'TechTypesId' => $software->TechTypesId,
                    'TechGroupId' => $software->TechGroupId,
                    'BrandId' => $software->BrandId,
                    'AssetId' => $clientId . '-' . ($maxAssetId + $index),
                    'AddressBookId' => $defaults->AddressBookId,
                    'DepartmentId' => $defaults->DepartmentId,
                    'ItemAssignedId' => $defaults->ItemAssignedId,
                    'LifeCycleStatusId' => $software->LifeCycleStatusId,
                    'Comment' => $clientId . '-' . ($maxAssetId + $index) . '$$^^' . $hardwareId,
                    'CreatedBy' => $this->aadUserId,
                    'UpdatedBy' => $this->aadUserId
                ]);

                array_push($newSoftwaresVersionArray, [
                    'AssetId' => $clientId . '-' . ($maxAssetId + $index) . '$$^^' . $hardwareId,
                    'AttributeId' => $this->productVersionId,
                    'TechAttributeValue' => $software->VERSION,
                ]);

                array_push($newSoftwaresHierarchy, [
                    'AssetId' => $clientId . '-' . ($maxAssetId + $index) . '$$^^' . $hardwareId,
                    'ClientId' => $clientId,
                    'HardwareId' => $hardwareId,
                    'SourceId' => $this->softwareSourceId,
                    'SoftwareId' => $software->ID,
                    'Assets' => $assets,
                    'MatchType' => 'Created'
                ]);
            }

            try {
                $this->bulkInsert($newSoftwaresArray,
                    $newSoftwaresVersionArray,
                    $newSoftwaresHierarchy,
                    $clientId,
                    $defaults
                );

                /**
                 * Set redis key to update charts count after assets created
                 */
                $clients = DB::table('Contract')->where('ClientIdFrom', $clientId)
                                        ->whereIn('ContractStatusId',
                                            [
                                                Contract::ACCEPTED,
                                                Contract::ACTIVE,
                                                Contract::REACTIVATED
                                            ])
                                        ->pluck('ClientIdTo')->toArray();
                Redis::set('updateTechChart: ' . $clientId, json_encode($clients));

                /**
                 * gererate QR for last created assets, check old 500 records too
                 */
                if(count($newSoftwaresArray)) {
                    Artisan::call('aithentic:generate-qr', ['--Ids' => json_encode($this->itemTechIds)]);
                }

                $unMatchAssets = [];
                $unMatchItemTechIds = [];
                $unMatchEntities = [];
                foreach($softwaresWithoutSameVersion as $software) {
                    array_push($unMatchAssets, (object)['ItemTechId' => $software->ItemTechId, 'AssetId' => $software->AssetId]);
                    array_push($unMatchItemTechIds, $software->ItemTechId);
                    array_push($unMatchEntities, $software->ID);
                }
                $this->unMatchAssets($unMatchAssets, $unMatchItemTechIds, $unMatchEntities, $assets, $clientId);

                Log::channel('auto-create-software')->info('createMatchDiscoveredSoftware method completed');
            } catch (QueryException $e) {
                Log::channel('auto-create-software')->error(json_encode(['Race condition occurred!', $this->currentRetries]));
                if($this->currentRetries < $this->maxRetries && str_contains($e->getMessage(), 'Duplicate entry') && str_contains($e->getMessage(), 'assetid')) {
                    $maxAssetId = ItemTech::where('ClientId', $clientId)
                    ->where('AssetId', 'like', "{$clientId}-%")
                    ->selectRaw("MAX(
                        CAST(
                            CASE
                                WHEN SUBSTRING_INDEX(AssetId, '-', -1) REGEXP '^[0-9]+$'
                                THEN SUBSTRING_INDEX(AssetId, '-', -1)
                                ELSE '0'
                            END AS UNSIGNED)
                        ) AS MaxAssetId")
                    ->first()->MaxAssetId + 1;
                    $this->createMatchDiscoveredSoftware($clientId,
                        $assets,
                        $defaults,
                        $hardwareId,
                        $maxAssetId);
                }
            }
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->error(json_encode([$e->getMessage(), 'creatematchdiscoveredsoftware method caught this exception', $e->getLine()]));
        }
    }

    /**
     * @SuppressWarnings("php:S107")
     */
    private function prepareChildAndParentAssetLog($clientId,
        $parentAssetId,
        $parentItemTechId,
        $childItemTechId,
        $childAssetId,
        &$parentLogArray,
        &$childLogArray,
        $type
    ) {
        try {
            Log::channel('auto-create-software')->info('Methodname:prepareChildAndParentAssetLog');
            array_push($childLogArray,[
                'ClientId' => $clientId,
                'ItemTechId' => $childItemTechId,
                'ItemTechStatus' => 1,
                'OldValue' => $type == 'Removed' ? $parentAssetId : '',
                'NewValue' => $type == 'Added' ? $parentAssetId : '',
                'AreaChanged' => 'Parent '.$type,
                'IsUpdate' => 1,
                'Comment' => __('message.asset_from_aad', ['name' => 'created']),
                'UpdatedBy' => $this->aadUserId
            ]);

            array_push($parentLogArray,[
                'ClientId' => $clientId,
                'ItemTechId' => $parentItemTechId,
                'ItemTechStatus' => 1,
                'OldValue' => $type == 'Removed' ? $childAssetId : '',
                'NewValue' => $type == 'Added' ? $childAssetId : '',
                'AreaChanged' => 'Component '.$type,
                'IsUpdate' => 1,
                'Comment' => __('message.asset_from_aad', ['name' => 'created']),
                'UpdatedBy' => $this->aadUserId
            ]);
            Log::channel('auto-create-software')->info('prepareChildAndParentAssetLog method completed');
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->error(json_encode([$e->getMessage(), 'preparelog method caught this exception', $e->getLine()]));
        }
    }

    private function unMatchAssets($unMatchAssets, $unMatchItemTechIds, $unMatchEntities, $assets, $clientId) {
        try {
            Log::channel('auto-create-software')->info('Methodname:unMatchAssets');
            $childLogArray = [];
            $parentLogArray = [];
            foreach($unMatchAssets as $childAsset) {
                foreach($assets as $parentItemTechId => $parentAssetId) {
                    $this->prepareChildAndParentAssetLog(
                        $clientId,
                        $parentAssetId,
                        $parentItemTechId,
                        $childAsset->ItemTechId,
                        $childAsset->AssetId,
                        $parentLogArray,
                        $childLogArray,
                        'Removed'
                    );
                }
            }

            DB::transaction(function() use ($unMatchItemTechIds, $unMatchEntities, $assets, $childLogArray, $parentLogArray){
                DB::table('MatchedAssets')
                    ->where(fn($q) => $q->whereIn('ItemTechId', $unMatchItemTechIds)
                        ->orWhereIn('EntityId', $unMatchEntities))
                    ->where('DataSourceId', $this->softwareSourceId)
                    ->update(
                        ['MatchedAssetsStatus' => ItemTech::DELETED]
                );
    
                DB::table('ItemTechHierarchy')
                    ->whereIn('ItemTechChildId', $unMatchItemTechIds)
                    ->whereIn('ItemTechParentId', array_keys($assets))
                    ->update(['ItemTechHierarchyStatus' => ItemTech::DELETED, 'UpdatedBy' => $this->aadUserId]);

                DB::table('ItemTechLog')->insert($childLogArray);
                DB::table('ItemTechLog')->insert($parentLogArray);
            });
            Log::channel('auto-create-software')->info('unMatchAssets method completed');
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->error(json_encode([$e->getMessage(), 'unmatchassets method caught this exception', $e->getLine()]));
        }
    }

    private function matchAssets($softwares, $assets, $clientId) {
        try {
            Log::channel('auto-create-software')->info('Methodname:matchAssets');

            $matchAssets = [];
            $hierarchy = [];

            $childLogArray = [];
            $parentLogArray = [];
            foreach($softwares as $childAsset) {
                foreach($assets as $parentItemTechId => $parentAssetId) {
                    $this->prepareChildAndParentAssetLog(
                        $clientId,
                        $parentAssetId,
                        $parentItemTechId,
                        $childAsset->ItemTechId,
                        $childAsset->AssetId,
                        $parentLogArray,
                        $childLogArray,
                        'Added'
                    );
                }
            }

            foreach($softwares as $software) {
                array_push($matchAssets, [
                    'ClientId' => $clientId,
                    'ItemTechId' => $software->ItemTechId,
                    'EntityId' => $software->ID,
                    'DataSourceId' => $this->softwareSourceId,
                    'MatchType' => 'Matched',
                    'CreatedBy' => $this->aadUserId,
                    'UpdatedBy' => $this->aadUserId
                ]);

                foreach($assets as $parentItemTechId => $parentAssetId) {
                    array_push($hierarchy, [
                        'ClientId' => $clientId,
                        'ItemTechChildId' => $software->ItemTechId,
                        'ItemTechParentId' => $parentItemTechId,
                        'CreatedBy' => $this->aadUserId,
                        'UpdatedBy' => $this->aadUserId
                    ]);
                }
            }

            DB::transaction(function() use ($matchAssets, $hierarchy, $childLogArray, $parentLogArray) {
                DB::table('MatchedAssets')->upsert(
                    $matchAssets,
                    ['EntityId', 'DataSourceId']
                );

                foreach ($hierarchy as $hierarchyData) {
                    ItemTechHierarchy::firstOrCreate(
                        [
                            'ClientId' => $hierarchyData['ClientId'],
                            'ItemTechChildId' => $hierarchyData['ItemTechChildId'],
                            'ItemTechParentId' => $hierarchyData['ItemTechParentId'],
                            'CreatedBy' => $hierarchyData['CreatedBy'],
                            'UpdatedBy' => $hierarchyData['UpdatedBy']
                        ]
                    );
                }

                DB::table('ItemTechLog')->insert($childLogArray);
                DB::table('ItemTechLog')->insert($parentLogArray);
            });
            Log::channel('auto-create-software')->info('matchAssets method completed');
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->error(json_encode([$e->getMessage(), 'matchassets method caught this exception', $e->getLine()]));
        }
    }

    private function softwaresClassification($data) {
        try {
            Log::channel('auto-create-software')->info('Methodname:softwaresClassification');
            $softwaresWithSameVersionMatched = [];
            $softwaresWithSameVersionUnmatched = [];
            $softwaresWithoutSameVersion = [];
            $newSoftwares = [];

            foreach($data as $softwares) {
                foreach(array_values($softwares->toArray()) as $softwareDetailsArray) {
                    $this->assignSoftwares(array_values($softwareDetailsArray), $softwaresWithSameVersionMatched, $softwaresWithSameVersionUnmatched, $softwaresWithoutSameVersion, $newSoftwares);
                }
            }
            Log::channel('auto-create-software')->info('softwaresClassification method completed');
            return [
                $softwaresWithSameVersionMatched,
                $softwaresWithSameVersionUnmatched,
                $softwaresWithoutSameVersion,
                $newSoftwares
            ];
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->error(json_encode([$e->getMessage(), 'softwaresClassification method caught this exception', $e->getLine()]));
        }
    }

    /**
     * @SuppressWarnings("php:S3776")
     */
    private function assignSoftwares(
        $softwareDetailsArray,
        &$softwaresWithSameVersionMatched,
        &$softwaresWithSameVersionUnmatched,
        &$softwaresWithoutSameVersion,
        &$newSoftwares
    ) {
        try {
            $softwaresWithoutSameVersionTemp = [];
            $newSoftwaresTemp = [];
            $softwaresWithSameVersionMatchedTemp = [];
            $softwaresWithSameVersionUnmatchedTemp = [];

            foreach($softwareDetailsArray as $software) {
                 /**
                 * @SuppressWarnings("php:S126")
                 */
                if ($software->CreatedVersion == 'create') {
                    array_push($newSoftwaresTemp, $software);
                } elseif ($software->CreatedVersion == 'unlink&create' && $software->ItemTechId == $software->MatchedItemTechId) {
                    array_push($softwaresWithoutSameVersionTemp, $software);
                } elseif ($software->CreatedVersion == 'link' && !$software->MatchedItemTechId) {
                    array_push($softwaresWithSameVersionUnmatchedTemp, $software);
                }
            }

            if(count($softwaresWithSameVersionMatchedTemp) > 0) {
                $softwaresWithSameVersionMatched = array_merge($softwaresWithSameVersionMatched, $softwaresWithSameVersionMatchedTemp);
            }

            if(count($softwaresWithSameVersionUnmatchedTemp) > 0) {
                $softwaresWithSameVersionUnmatched = array_merge($softwaresWithSameVersionUnmatched, $softwaresWithSameVersionUnmatchedTemp);
            }

            if(count($softwaresWithoutSameVersionTemp) > 0) {
                $softwaresWithoutSameVersion = array_merge($softwaresWithoutSameVersion, $softwaresWithoutSameVersionTemp);
            }

            if(count($newSoftwaresTemp) > 0) {
                $newSoftwares = array_merge($newSoftwares, $newSoftwaresTemp);
            }
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->error(json_encode([$e->getMessage(), 'assignsoftwares method caught this exception', $e->getLine()]));
        }
    }

    private function logMissingSoftwarePipelineAssets($clientId, $hardwareId) {
        try {
            $data = $this->getSoftwareWithBrandProductMasterQuery('leftJoin', $clientId, $hardwareId)
                ->select(
                    'btm.SrcBrandId as TranslationBrandId',
                    'sp.PUBLISHER as SourceBrandName',
                    'sp.ID as SourceBrandId',
                    'a1.ScrName as TranslationProductName',
                    'sn.NAME as SourceProductName',
                    'sn.ID as SourceProductId',
                )
                ->get();
    
            // Initialize logs array
            $logs = [];
    
            foreach ($data as $row) {
                if (is_null($row->TranslationBrandId)) {
                    $logs[] = [
                        'ClientId'        => $clientId,
                        'SourceEntityId'  => $row->SourceBrandId,
                        'SourceDataType'  => 'BrandName',
                        'SourceDataValue' => $row->SourceBrandName,
                        'DataSourceId'    => OCS_SOFTWARE_SOURCE_ID,
                        'Reason'          => 'Brand missing in BrandTranslationMain table'
                    ];
                }
                if (is_null($row->TranslationProductName)) {
                    $logs[] = [
                        'ClientId'        => $clientId,
                        'SourceEntityId'  => $row->SourceProductId,
                        'SourceDataType'  => 'ProductName',
                        'SourceDataValue' => $row->SourceProductName,
                        'DataSourceId'    => OCS_SOFTWARE_SOURCE_ID,
                        'Reason'          => 'Product missing in SoftwareNameTranslation table'
                    ];
                }
            }
    
            // Insert logs if not empty
            if (!empty($logs)) {
                MissingSoftwarePipelineAssetsLogsModel::upsert(
                    $logs,
                    ['SourceDataType', 'SourceDataValue'],
                    ['SourceEntityId']
                );
                Log::channel('auto-create-software')->info('Missing brands logged successfully');
            }
        } catch (\Exception $e) {
            Log::channel('auto-create-software')
                ->error(json_encode([$e->getMessage(), 'logMissingSoftwarePipelineAssets method caught this exception', $e->getLine()]));
        }
    }

    private function getSoftwareWithBrandProductMasterQuery($joinType, $clientId, $hardwareId) {
        return DB::connection('mysql_ocs')
            ->table('software as s')
            ->join(EXT_SW_LINK_AS_SL, function ($join) {
                    $join->on('sl.NAME_ID', '=', 's.NAME_ID')
                        ->on('sl.VERSION_ID', '=', 's.VERSION_ID')
                        ->on('sl.PUBLISHER_ID', '=', 's.PUBLISHER_ID');
            })
            ->join('software_version as sv', 'sv.ID', '=', 's.VERSION_ID')
            ->join('software_name as sn', 'sn.ID', '=', 's.NAME_ID')
            ->join('software_publisher as sp', 'sp.ID', '=', 's.PUBLISHER_ID')
            ->{$joinType}("{$this->apiDbName}.BrandTranslationMain as btm", function ($q) {
                $q->on('btm.SrcBrandName', 'sp.PUBLISHER')
                    ->where('btm.DataSource', 'ocs');
            })
            ->{$joinType}($this->apiDbName . '.SoftwareNameTranslation as a1', 'a1.ScrName', 'sn.NAME')
            ->{$joinType}($this->apiDbName . '.BrandProductMaster as a2', function ($q) use ($clientId) {
                $q->on('a2.ProductId', '=', 'a1.TranslationName')
                    ->whereColumn('a2.BrandId', 'btm.AithBrandId')
                    ->where(fn($q) => $q->where('a2.TechTypesId', 6)->orWhere('a2.TechTypesId', 2))
                    ->whereIn('a2.ClientId', [$clientId, ADMIN_CLIENT_ID]);
            })->where('s.HARDWARE_ID', $hardwareId);
    }
}
