<?php

namespace App\Jobs\v1;

use App\Events\v1\ExportFiles;
use App\Models\Alerts\Alert;
use App\Models\Contract\Contract;
use App\Models\Contract\ContractItemTech;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// constant
class TechAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $productId;
    protected $assignedClientId;
    protected $userId;
    protected $updateOrCreate;
    protected $itemTechId;
    protected $location;
    protected $assignedUserId;
    protected $clientId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(
        $productId,
        $assignedClientId,
        $assignedUserId,
        $updateOrCreate,
        $itemTechId,
        $userId,
        $clientId,
        $location = null
    )
    {
        $this->assignedClientId = $assignedClientId;
        $this->productId = $productId;
        $this->userId = $userId;
        $this->updateOrCreate = $updateOrCreate;
        $this->itemTechId = $itemTechId;
        $this->location = $location;
        $this->assignedUserId = $assignedUserId;
        $this->clientId = $clientId;
    }

    /**
     * find all partner, partner's team members, and logged in user team members
     * create an entry in alert table.
     *
     * @return void
     */
    public function handle()
    {

        $contractIds = ContractItemTech::where([
                            'ItemTechId' => $this->itemTechId,
                            'ContractItemTechStatus' => ContractItemTech::ACTIVE
                        ])->pluck('ContractId')->toArray();

        $partnerClientIds = Contract::whereIn('ContractId', $contractIds)
            ->where('ContractStatusId', Contract::ACTIVE)
            ->selectRaw(
                '(Case when ClientIdTo = ?
                    then ClientIdFrom when ClientIdFrom = ? 
                    then ClientIdTo else "0" end) as ClientId, ContractId',
                [$this->clientId, $this->clientId]
            )
            ->distinct()
            ->pluck('ClientId')->toArray();
        // get only active contracts
        $partnerContracts = Contract::whereIn('ContractId', $contractIds)
                                ->where('ContractStatusId', Contract::ACTIVE)->pluck('ContractId')->toArray();

        $partnerUsers = UserClientLink::join('User as u', 'u.UserId', 'UserClientLink.UserId')
                                        ->where('UserStatus', ACTIVE)
                                        ->whereIn('ClientId', $partnerClientIds)
                                        ->distinct()
                                        ->pluck('ClientId', 'u.UserId')->toArray();
        $loggedInUsers = UserClientLink::join('User as u', 'u.UserId', 'UserClientLink.UserId')
                                        ->where('UserStatus', ACTIVE)
                                        ->where('ClientId', $this->clientId)
                                        ->distinct()
                                        ->pluck('ClientId', 'u.UserId')->toArray();

        $itemTech = ItemTech::find($this->itemTechId);
        $itemAssigned = ItemAssigned::where('ItemAssignedId', $itemTech->ItemAssignedId)->first();
        if($itemAssigned) {
            $assignedId = $itemAssigned->UserId;
        }
        $assetId = $itemTech->AssetId;

        if ($this->updateOrCreate == CREATE) {
            $template = DB::table('AlertTemplate')
                        ->where('AlertTemplateId', Alert::ITEM_ADDED)
                        ->first()->TemplateDesc;
        } elseif (($this->updateOrCreate == UPDATE && !$this->location) || ($this->updateOrCreate == DELETE)) {
            $template = DB::table('AlertTemplate')
                        ->where('AlertTemplateId', Alert::ITEM_UPDATED)
                        ->first()->TemplateDesc;
        } else {
            $template = DB::table('AlertTemplate')
                        ->where('AlertTemplateId', Alert::ASSET_LOCATION_CHANGE_PARTNER)
                        ->first()->TemplateDesc;
        }

        $user = User::find($this->userId);
        foreach ($partnerUsers as $userId => $clientId) {
            $url = UserRoleLink::where('UserId', $userId)->first();
            if(($url &&
                $url->RoleId === UserRole::ASSET_USER &&
                isset($assignedId) && $assignedId === $userId) ||
                $url->RoleId !== UserRole::ASSET_USER) {
                $isAlertPerimssion = checkAlertsPermission($userId, ASSETS_ALERTS);
                if($isAlertPerimssion) {
                    $alert = Alert::create([
                        'ClientId' => $clientId,
                        'UserId' => $userId,
                        'AlertSourceTypeId' => $this->updateOrCreate == CREATE ?
                            Alert::ITEM_ADDED : ($this->updateOrCreate == UPDATE_LOCATION ?
                                Alert::ASSET_LOCATION_CHANGE_PARTNER : Alert::ITEM_UPDATED),
                        'AlertType' => 'Change',
                        'EntityId' => $this->itemTechId,
                        'Content' => $this->updateOrCreate == UPDATE_LOCATION ?
                            str_replace(['<Id>', '<User>'],
                                [
                                    implode(', ',
                                    Contract::whereIn('ContractId', $partnerContracts)
                                        ->pluck('ContractIdReference')->toArray()),
                                    $user->FirstName . ' ' . $user->LastName],
                                        $template) : str_replace(['<Id>', '<User>'],
                                    [$assetId, $user->FirstName . ' ' . $user->LastName],$template),
                        'CreatedAt' => Carbon::now('UTC'),
                        'UpdatedAt' => Carbon::now('UTC')
                    ]);
                    $alertData = Alert::with('source')
                        ->where('AlertId', $alert->AlertId)
                        ->selectRaw('UserId ,AlertId ,ClientId,
                            AlertSourceTypeId, EntityId AS EI,
                            IsRead ,Content , AlertType,
                            Status,UpdatedAt,CreatedAt')->first()->toArray();
                    ExportFiles::dispatch(TECHNOLOGY_ALERT, [], $this->userId, UPDATE_LOCATION, $userId, $alertData);
                }
            }
        }

        //change template for end user only for update location
        if ($this->updateOrCreate == UPDATE_LOCATION)
            $template = DB::table('AlertTemplate')
                ->where('AlertTemplateId', Alert::ITEM_LOCATION_UPDATED)->first()->TemplateDesc;

        if ($this->updateOrCreate == DELETE) {
            $template = str_replace('updated', 'deleted', $template);
        }
        foreach ($loggedInUsers as $userId => $clientId) {

            if ($userId == $this->userId) {
                $userName = 'You';
            } else {
                $userName = $user->FirstName . ' ' . $user->LastName;
            }
            $url = UserRoleLink::where('UserId', $userId)->first();
            if(($url && $url->RoleId === UserRole::ASSET_USER
                && isset($assignedId) && $assignedId === $userId)
                || $url->RoleId !== UserRole::ASSET_USER) {
                $isAlertPerimssion = checkAlertsPermission($userId, ASSETS_ALERTS);
                if($isAlertPerimssion) {
                    $alert = Alert::create([
                        'ClientId' => $clientId,
                        'UserId' => $userId,
                        'AlertSourceTypeId' => $this->updateOrCreate == CREATE ?
                            Alert::ITEM_ADDED : (
                                    $this->updateOrCreate == UPDATE_LOCATION ? Alert::ASSET_LOCATION_CHANGE_PARTNER : Alert::ITEM_UPDATED
                            ),
                        'AlertType' => 'Change',
                        'EntityId' => $this->itemTechId,
                        'Content' => str_replace(['<Id>', '<User>'], [$assetId, $userName], $template),
                        'CreatedAt' => Carbon::now('UTC'),
                        'UpdatedAt' => Carbon::now('UTC')
                    ]);

                    $alertData = Alert::with('source')->where('AlertId', $alert->AlertId)
                        ->selectRaw('UserId ,AlertId,
                            ClientId ,AlertSourceTypeId,
                            EntityId AS EI ,IsRead ,Content,
                            AlertType,Status,UpdatedAt,CreatedAt')->first()->toArray();
                    ExportFiles::dispatch(TECHNOLOGY_ALERT, [], $this->userId, CREATE, $userId, $alertData);
                }
            }
        }

    }

    public function failed(Exception $e)
    {

        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
