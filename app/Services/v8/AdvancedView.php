<?php

namespace App\Services\v8;

use App\Models\Contract\Contract;
use App\Models\Permission\ClientUserModulePermission;
use App\Models\Technology\ItemTech;
use App\Models\Technology\ItemTechView;
use App\Services\Traits\v8\TechnologyTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AdvancedView {
    use TechnologyTrait;

    /**
     * @var object
     */
    public static $query;

    /**
     * check if current user is partner
     * if partner then get his companyid
     * acc to companyid fetch contracts
     * get items list along with permissions from ContractItemTech
     */
    public static function getContractItems($req) {
        try {
            $user = auth('api')->user();
            $contractIds = Contract::where('CompanyIdTo', property_exists($req, 'Export') &&
                        $req->Export ?
                        $req->CompanyId :
                        $user->userClientLink->CompanyId
                    )
                ->join('ContractType as ct', 'ct.ContractTypeId', '=', 'Contract.ContractTypeId')
                ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                ->where('ct.ClientRoleIdTo', property_exists($req, 'Export') &&
                        $req->Export ?
                        $req->RoleId :
                        $user->userClientLink->userClient->RoleId
                        )
                ->pluck('ContractPermissionId', 'ContractId')->toArray();

            $contractItems = DB::table('ContractItemTech')
                            ->whereIn('ContractItemTechStatus', [1, 2, 4])
                            ->whereIn('ContractId', array_keys($contractIds))
                            ->get();

            $items = array();
            // get each contract with permission
            foreach ($contractIds as $contractId => $permissionId) {
                //get list of itemtechid from contract
                $itemTechId = $contractItems->where('ContractId', '=', $contractId)
                            ->pluck('ContractItemTechStatus', 'ItemTechId');
                //return multiple values as one contract can have multiple tech
                // associate permission with each itemtech
                foreach ($itemTechId as $techId => $status) {
                    $obj = new \stdClass;
                    $obj->Status = $status;
                    // check if there is already tech exists with permission read, then overwrite it
                    if ((array_key_exists($techId, $items) &&
                        $items[$techId]->Permission == 1) ||
                        !array_key_exists($techId, $items)
                        ) {
                        $obj->Permission = $permissionId;
                    } else {
                        $obj->Permission = 1;
                    }
                    $items[$techId] = $obj;
                }
            }
            return self::getAddedTechListing($req, $items);
        } catch (Exception $e) {
            Log::info($e->getMessage());
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

     /**
     * display all tech added by logged in client
     */
    private static function getAddedTechListing($req, $itemIds) {
        try {
            $clientId = self::getClientId($req);
            DB::statement("SET SESSION group_concat_max_len = 2048");
            self::$query  = ItemTechView::getAssetData($clientId);

            $perPageCount = !property_exists($req, 'PerPage') ? ItemTech::PAGE_COUNT_10 : $req->PerPage;
            self::$query = self::addfilter(self::$query, $req, $itemIds);

            // Apply sorting
            self::$query = self::applySorting(self::$query, $req);

            if (isset($req->filterModel) && count($req->filterModel)) {
                self::$query = self::applyAdvancedFilters($req, self::$query);
            }

            return (property_exists($req, 'Export') && $req->Export)
            ? self::$query->orderBy('CreatedAt')->get()
            : self::$query->orderBy('CreatedAt')->paginate($perPageCount);
        } catch (Exception $e) {
             throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public static function getClientDynamicAttributes() {
        try {
            $user = auth('api')->user();
            $clientId = $user->userClientLink->ClientId;
            $techAttributes = self::getTechAttributes($clientId);
            $costTypeAttributes = self::getCostTypeAttributes($clientId);

            return array_merge($techAttributes, $costTypeAttributes);
        } catch (Exception $e) {
             throw new Exception($e->getMessage()); //NOSONAR
        }
    }


}
