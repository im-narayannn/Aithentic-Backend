<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Models\Alerts\Alert;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Models\User\User;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use App\Services\Traits\v7\AlertTrait;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** php:S112 is Used to ignore the throw Generic exception sonar error
* @SuppressWarnings("php:S112")
*/
class AADAlertV7 implements ShouldQueue {
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, AlertTrait;
    protected $productId;
    protected $assignedClientId;
    protected $userId;
    protected $type;
    protected $itemTechId;
    protected $assignedUserId;
    protected $clientId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(...$req) {
        $this->productId = $req[0];
        $this->assignedClientId = $req[1];
        $this->assignedUserId = $req[2];
        $this->type = $req[3];
        $this->itemTechId = $req[4];
        $this->userId = $req[5];
        $this->clientId = $req[6];
    }

    /**
     * find all partner, partner's team members, and logged in user team members
     * create an entry in alert table.
     * @return void
     */
    public function handle() {

        $contractIds = $this->getAlertContractIds([$this->itemTechId]);

        $partnerClientIds = $this->getAlertPartnerClientIds($contractIds, $this->clientId);

        $partnerUsers = $this->getAlertPartnerUsers($partnerClientIds);
        
        $loggedInUsers = $this->getAlertLoggesInUsers($this->clientId);

        $itemTech = ItemTech::find($this->itemTechId);

        $user = User::find($this->userId);
        $this->sendOCSAlert($partnerUsers, $user, $itemTech);
        $this->sendOCSAlert($loggedInUsers, $user, $itemTech);
        
    }

    /**
     * Function to send the alerts to the alert users on realtime using job [EXPRORTFILES]
     */
    private function sendOCSAlert($alertUsers, $user, $itemTech) {
        try {
            $itemAssigned = ItemAssigned::where('ItemAssignedId', $itemTech->ItemAssignedId)->first();
            if ($itemAssigned) {
                $assignedId = $itemAssigned->UserId;
            }
            foreach ($alertUsers as $userId => $clientId) {
                $url = UserRoleLink::where('UserId', $userId)->first();
                $isAssetUserWithAssignedId = $url &&
                    $url->RoleId === UserRole::ASSET_USER &&
                    isset($assignedId) &&
                    $assignedId === $userId;
                    
                if ($isAssetUserWithAssignedId ||
                    $url->RoleId !== UserRole::ASSET_USER) {
    
                    $isAlertPerimssion = checkAlertsPermission($userId, ASSETS_ALERTS);
    
                    if ($isAlertPerimssion) {
                        $replacements = [
                            '<UserName>' => $user->FirstName . " " . $user->LastName,
                            '<Asset Id>' => $itemTech->AssetId
                        ];
                        $alert = $this->createOCSAlert($clientId, $userId, $replacements);
                        $alertData = $this->getAlertData($alert);
                        ExportFiles::dispatch(TECHNOLOGY_ALERT, [], $this->userId, CREATE, $userId, $alertData);
                    }
                }
            }
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * Function to create the Alert for ocs in the database
     */
    private function createOCSAlert($clientId, $userId, $replacements) {
        try {
            $alertSourceTypeId = $this->getOCSAlertSourceTypeId($this->type);
            $template = $this->getTemplete($alertSourceTypeId);
            
            return Alert::create([
                'ClientId' => $clientId,
                'UserId' => $userId,
                'AlertSourceTypeId' => $alertSourceTypeId ,
                'AlertType' => 'Change',
                'EntityId' => $this->itemTechId,
                'Content' => str_replace(array_keys($replacements), array_values($replacements), $template),
                'CreatedAt' => Carbon::now('UTC'),
                'UpdatedAt' => Carbon::now('UTC')
            ]);
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
}
