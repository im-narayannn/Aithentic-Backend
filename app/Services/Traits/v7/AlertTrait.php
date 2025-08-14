<?php

namespace App\Services\Traits\v7;

use App\Models\Alerts\Alert;
use App\Models\Contract\Contract;
use App\Models\Contract\ContractItemTech;
use App\Models\User\UserClientLink;
use Exception;
use Illuminate\Support\Facades\DB;

/** php:S112 is Used to ignore the throw Generic exception sonar error
* @SuppressWarnings("php:S112")
| This trait is assocaited with the alerts
  the included files are: - [TechAlertV7, AADAlertv7]
*/
trait AlertTrait {

    public function getAlertContractIds($itemTechId) {
        try {
            return ContractItemTech::whereIn('ItemTechId', $itemTechId)->where([
                'ContractItemTechStatus' => ContractItemTech::ACTIVE
            ])->pluck('ContractId')->toArray();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function getAlertPartnerClientIds($contractIds, $clientId) {
        try {
            return Contract::whereIn('ContractId', $contractIds)
                ->where('ContractStatusId', Contract::ACTIVE)
                ->selectRaw(
                    '(Case when ClientIdTo = ?
                    then ClientIdFrom when ClientIdFrom = ?
                    then ClientIdTo else "0" end) as ClientId, ContractId',
                    [$clientId, $clientId]
                )
                ->distinct()
                ->pluck('ClientId')->toArray();
        } catch (Exception $e) {
              throw new Exception($e->getMessage());
        }
    }

    public function getAlertpartnerContracts($contractIds) {
        try {
            return Contract::whereIn('ContractId', $contractIds)
                ->where('ContractStatusId', Contract::ACTIVE)->pluck('ContractId')->toArray();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function getAlertPartnerUsers($partnerClientIds) {
        try {
            return UserClientLink::join('User as uu', 'uu.UserId', 'UserClientLink.UserId')
            ->where('UserStatus', ACTIVE)
                ->whereIn('ClientId', $partnerClientIds)
                ->distinct()
                ->pluck('ClientId', 'uu.UserId')->toArray();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * for software cron job
     */
    public function getAlertUsersSoftware($partnerClientIds) {
        try {
            $userInfo = DB::table('UserClientLink')
                ->join('User as u', 'u.UserId', 'UserClientLink.UserId')
                ->join('UserRoleLink as url', 'url.UserId', 'u.UserId')
                ->where('UserStatus', ACTIVE)
                ->whereIn('ClientId', $partnerClientIds)
                ->distinct()
                ->select('ClientId', 'u.UserId', 'url.RoleId');
            
            $permission = DB::table('Module as m')
                            ->Join('ModulePermission as mp', function($q) {
                                $q->on('m.ModuleId', 'mp.ModuleId')
                                ->where('mp.Permissionname', ASSETS_ALERTS);
                            })
                            ->Join('ClientUserModulePermission as cm', function($q) {
                                $q->on('mp.ModulePermissionId', 'cm.ModulePermissionId')
                                    ->where('cm.Access', 'Action');
                            })->select('cm.UserRoleId', 'cm.Access');
            return DB::table($userInfo, 'tmp')
                ->joinSub($permission, 'tmp1', 'tmp1.UserRoleId', 'tmp.RoleId')
                ->selectRaw('tmp.ClientId, tmp.UserId, tmp.RoleId, tmp1.Access')
                ->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function getAlertLoggesInUsers($clientId) {
        try {
            return UserClientLink::join('User as u', 'u.UserId', 'UserClientLink.UserId')
            ->where('UserStatus', ACTIVE)
                ->where('ClientId', $clientId)
                ->distinct()
                ->pluck('ClientId', 'u.UserId')->toArray();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function getAlertData($alert) {
        try {
            return Alert::with('source')
            ->where('AlertId', $alert->AlertId)
                ->selectRaw('UserId ,AlertId ,ClientId,
                AlertSourceTypeId, EntityId AS EI,
                IsRead ,Content , AlertType,
                Status,UpdatedAt,CreatedAt')->first()->toArray();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * Funtion to get the AlertSouceTypeId from the database
     * based upon the type of the alert
     */
    private function getOCSAlertSourceTypeId($type) {
        try {
            $sourceDesc = ($type === CREATE) ?
                Alert::OCS_CREATED :
                Alert::OCS_MATCHED;
            return DB::table('AlertSourceType')
            ->where('SourceDesc', $sourceDesc)
                ->value('AlertSourceTypeId');
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * function to get the template from the database based on the
     * alertSouceTypeId
     */
    private function getTemplete($alertSourceTypeId) {
        try {
            return DB::table('AlertTemplate')
            ->where('AlertSourceTypeId', $alertSourceTypeId)
            ->first()->TemplateDesc;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
}
