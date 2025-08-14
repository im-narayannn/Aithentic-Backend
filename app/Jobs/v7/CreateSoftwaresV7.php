<?php

namespace App\Jobs\v7;

use App\Models\Technology\ItemTech;
use App\Models\Technology\ItemTechAttributes;
use App\Models\Technology\TechGroupTechTypeLink;
use App\Models\Technology\TechGroupTypeTechAttrbuteLink;
use App\Models\Technology\TechTypeTechAttributeLink;
use App\Services\v7\Technology;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class CreateSoftwaresV7 implements ShouldQueue {
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $request;
    protected $attributes;
    protected $entity;
    protected $entityId;
    protected $name;
    protected $createdOrMatched;
    protected $assets;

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
     * redis variable
     */
    protected $redisVariable = ':sotwares_count';


    public function toArray() {
        return $this->request;
    }
    
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($request, $attributes, $entity, $entityId, $name, $createdOrMatched, $assets) {
        $this->request = $request;
        $this->attributes = $attributes;
        $this->entity = $entity;
        $this->entityId = $entityId;
        $this->name = $name;
        $this->createdOrMatched = $createdOrMatched;
        $this->assets = $assets;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle() {
        try {
            if($this->createdOrMatched == 'Created') {
                $req = new Request();
                $req->merge($this->request);
                $techExists = DB::table('ItemTech as a1')
                    ->join('ItemTechAttributes as a2', 'a2.ItemTechId', 'a1.ItemTechId')
                    ->where('a1.BrandProductId', $req->BrandProductId)
                    ->where('a1.ClientId', $req->ClientId)
                    ->where('a2.AttributeId', $this->productVersionId)
                    ->where('a2.TechAttributeValue', explode('$$^^', $this->attributes['Product Version'])[1])
                    ->where('ItemTechStatus', '<>', ItemTech::DELETED)
                    ->first();
                if(!$techExists) {
                    $tech = Technology::createItemTech($req, false, true);
                    if ($tech) {
                        $this->createAttributes(
                            $req->TechTypesId,
                            $req->TechGroupId,
                            $tech['ItemTechId'],
                            $this->attributes
                        );
                        $this->matchAsset([
                            $this->entityId,
                            $this->entity,
                            $tech['ItemTechId'],
                            $req->HardwareId,
                            null,
                            $this->name,
                            $this->createdOrMatched,
                            $req->ClientId,
                            $req->UserId,
                            $req->aadUserId
                        ]);
                        $this->updateRedisStatus($req->ClientId, $req->HardwareId);
                    }
                }
            } elseif($this->createdOrMatched == 'Matched') {
                $this->matchAsset([
                    $this->request[0],
                    $this->request[1],
                    $this->request[2],
                    $this->request[3],
                    $this->request[4],
                    $this->request[5],
                    $this->createdOrMatched,
                    $this->request[6],
                    $this->request[7],
                    $this->request[8],
                ]);
                $this->updateRedisStatus($this->request[7], $this->request[3]);
            } else {
                foreach($this->assets as $asset) {
                    $request = new Request();
                    $request->replace([
                        'ItemTechId' => $asset,
                        'ChildId' => $this->request->ItemTechId,
                        'AssetDiscoverySoftwareFromCommand' => true,
                        'ClientId' => $this->request->ClientId
                    ]);
                    $delinkSoftware = (new Technology)->delinkTech($request);
                    if ($delinkSoftware) {
                        $delinkItem = ItemTech::find($asset);
                        Technology::insertInLog(
                            $asset,
                            'Component Removed',
                            $delinkItem->LifeCycleStatusId,
                            __('message.asset_from_aad', ['name' => 'delinked']),
                            $this->request->aadUserId,
                            $delinkItem->UpdatedAt,
                            '',
                            '',
                            $delinkItem->ItemAssignedId,
                            null,
                            1
                        );
                        Technology::insertInLog(
                            $this->request->ItemTechId,
                            'Parent Removed',
                            $delinkItem->LifeCycleStatusId,
                            __('message.asset_from_aad', ['name' => 'delinked']),
                            $this->request->aadUserId,
                            $delinkItem->UpdatedAt,
                            '',
                            '',
                            $delinkItem->ItemAssignedId,
                            null,
                            1
                        );
                    }
                }
                DB::connection('mysql_ocs')
                    ->table('matched_assets')
                    ->where('HARDWARE_ID', $this->request->HARDWARE_ID)
                    ->where('ITEMTECHID', $this->request->ItemTechId)
                    ->update(['STATUS' => 'Deleted']);
            }
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->info($e->getMessage());
        }
    }

    private function matchAsset($req) {
        try {
            // Assign arguments to specific variables
            $entityId = $req[0];
            $entity = $req[1];
            $itemTechId = $req[2];
            $hardwareId = $req[3];
            $uuid = $req[4];
            $deviceName = $req[5];
            $matchedOrCreated = $req[6];
            $clientId = $req[7];
            $userId = $req[8];
            $aadUserId = $req[9];
            DB::table(config('database.connections.mysql_ocs.database') . '.matched_assets')
                ->insert([
                    'ENTITYID' => $entityId,
                    'ENTITY' => $entity,
                    'ITEMTECHID' => $itemTechId,
                    'HARDWARE_ID' => $hardwareId,
                    'UUID' => $uuid,
                    'ClientId' => $clientId,
                    'MACADDR' => null,
                    'DEVICENAME' => $deviceName,
                    'MATCH_TYPE' => $matchedOrCreated
                ]);
            foreach($this->assets as $asset) {
                $request = new Request();
                $request->replace([
                    'ItemTechId' => $asset,
                    'ChildId' => [$itemTechId],
                    'AssetDiscoverySoftwareFromCommand' => true,
                    'UserId' => $userId,
                    'ClientId' => $clientId,
                    'aadUserId' => $aadUserId,
                ]);
                (new Technology)->linkTech($request);
            }
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->info($e->getMessage());
        }
    }

    private function createAttributes($techTypesId, $techGroupId, $itemTechId, $assetAttributes) {
        try {
            $assetAttributes = array_values($assetAttributes);
            // global data associated
            // with tech type only
            $techAttributes = TechTypeTechAttributeLink::with('techAttribute')
                ->where(['TechTypesId' => $techTypesId])
                ->whereHas('techAttribute', fn($q) => $q->where('TechAttributesStatus', 'Active'))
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
                    ->whereHas('techAttribute', fn($q) => $q->where('TechAttributesStatus', 'Active'))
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
                        $newAttributes['DYNA_' . $attribute] = $assetAttribute[1];
                        array_push($attribueKeys, 'DYNA_' . $attribute);
                    }
                }

                if (!$attributePresent) {
                    array_push($attribueKeys, 'DYNA_' . $attribute);
                    $newAttributes['DYNA_' . $attribute] = '';
                }
            }
            $newAttributes['Type'] = 'Save';
            $newAttributes['ItemTechId'] = $itemTechId;

            Technology::createItemtechAttributes($attribueKeys, $newAttributes, $itemTechId);
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->info($e->getMessage());
        }
    }

    private function updateRedisStatus($clientId, $hardwareId) {
        try {
            Redis::set('softwares-'.$clientId.'-'.$hardwareId.$this->redisVariable,
                (int)Redis::get('softwares-'.$clientId.'-'.$hardwareId.$this->redisVariable)-1);

            if((int)Redis::get('softwares-'.$clientId.'-'.$hardwareId.$this->redisVariable) == 0) {
                Redis::del('softwares-'.$clientId.'-'.$hardwareId.':status');
                Redis::del('softwares-'.$clientId.'-'.$hardwareId.$this->redisVariable);
            }
        } catch (\Exception $e) {
            Log::channel('auto-create-software')->info($e->getMessage());
        }
    }
}
