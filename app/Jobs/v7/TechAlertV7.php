<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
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
use App\Services\Traits\v7\AlertTrait;

class TechAlertV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, AlertTrait;

    protected $productId;
    protected $assignedClientId;
    protected $userId;
    protected $updateOrCreate;
    protected $itemTechId;
    protected $location;
    protected $assignedUserId;
    protected $clientId;
    protected $socket;
    protected $alertsWithoutSocket = [];

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(...$req)
    {
        $this->productId = $req[0];
        $this->assignedClientId = $req[1];
        $this->assignedUserId = $req[2];
        $this->updateOrCreate = $req[3];
        $this->itemTechId = $req[4];
        $this->userId = $req[5];
        $this->clientId = $req[6];
        $this->socket = $req[7];
        $this->location = isset($req[8]) ? $req[8] : null;
    }

    /**
     * find all partner, partner's team members, and logged in user team members
     * create an entry in alert table.
     |NEED TO BE REFACTORED
     * @return void
     */
    public function handle() {//NOSONAR

        $contractIds = $this->getAlertContractIds([$this->itemTechId]);
        $partnerClientIds = $this->getAlertPartnerClientIds($contractIds, $this->clientId);
        // get only active contracts
        $partnerContracts = $this->getAlertpartnerContracts($contractIds);

        $partnerUsers = $this->getAlertPartnerUsers($partnerClientIds);

        $loggedInUsers = $this->getAlertLoggesInUsers($this->clientId);

        $itemTech = ItemTech::find($this->itemTechId);
        $itemAssigned = ItemAssigned::where('ItemAssignedId', $itemTech->ItemAssignedId)->first();
        if ($itemAssigned) {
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

        $user = DB::table('User')->where('UserId', $this->userId)->first();
        foreach ($partnerUsers as $userId => $clientId) {
            $url = UserRoleLink::where('UserId', $userId)->first();
            if (($url &&
                $url->RoleId === UserRole::ASSET_USER &&
                isset($assignedId) && $assignedId === $userId) ||
                $url->RoleId !== UserRole::ASSET_USER) {
                $isAlertPerimssion = checkAlertsPermission($userId, ASSETS_ALERTS);
                if ($isAlertPerimssion) {
                    $alertSourceTypeId = $this->getAlertType($this->updateOrCreate);
                    if($this->socket) {
                        $alert = Alert::create([
                            'ClientId' => $clientId,
                            'UserId' => $userId,
                            'AlertSourceTypeId' => $alertSourceTypeId ,
                            'AlertType' => 'Change',
                            'EntityId' => $this->itemTechId,
                            'Content' => $this->updateOrCreate == UPDATE_LOCATION ?
                                        str_replace(
                                            [
                                                '<Id>',
                                                USER
                                            ],
                                            [
                                                implode(', ',
                                                    Contract::whereIn('ContractId', $partnerContracts)
                                                        ->pluck('ContractIdReference')
                                                        ->toArray()
                                                ),
                                                $user->FirstName . ' ' . $user->LastName
                                            ],
                                            $template
                                        ) :
                                        str_replace(
                                            [
                                                '<Id>',
                                                USER
                                            ],
                                            [
                                                $assetId,
                                                $user->FirstName . ' ' . $user->LastName
                                            ],
                                            $template
                                        ),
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
                    } else {
                        array_push($this->alertsWithoutSocket, [
                            'ClientId' => $clientId,
                            'UserId' => $userId,
                            'AlertSourceTypeId' => $alertSourceTypeId ,
                            'AlertType' => 'Change',
                            'EntityId' => $this->itemTechId,
                            'Content' => $this->updateOrCreate == UPDATE_LOCATION ?
                                        str_replace(
                                            [
                                                '<Id>',
                                                USER
                                            ],
                                            [
                                                implode(', ',
                                                    Contract::whereIn('ContractId', $partnerContracts)
                                                        ->pluck('ContractIdReference')
                                                        ->toArray()
                                                ),
                                                $user->FirstName . ' ' . $user->LastName
                                            ],
                                            $template
                                        ) :
                                        str_replace(
                                            [
                                                '<Id>',
                                                USER
                                            ],
                                            [
                                                $assetId,
                                                $user->FirstName . ' ' . $user->LastName
                                            ],
                                            $template
                                        ),
                            'CreatedAt' => Carbon::now('UTC'),
                            'UpdatedAt' => Carbon::now('UTC')
                        ]);
                    }
                }
            }
        }

        //change template for end user only for update location
        if ($this->updateOrCreate == UPDATE_LOCATION) {
            $template = DB::table('AlertTemplate')
                ->where('AlertTemplateId', Alert::ITEM_LOCATION_UPDATED)->first()->TemplateDesc;
        }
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
            if (($url && $url->RoleId === UserRole::ASSET_USER
                && isset($assignedId) && $assignedId === $userId)
                || $url->RoleId !== UserRole::ASSET_USER) {
                $isAlertPerimssion = checkAlertsPermission($userId, ASSETS_ALERTS);
                if ($isAlertPerimssion) {
                    $alertType = $this->getAlertType($this->updateOrCreate);
                    if($this->socket) {
                        $alert = Alert::create([
                            'ClientId' => $clientId,
                            'UserId' => $userId,
                            'AlertSourceTypeId' => $alertType,
                            'AlertType' => 'Change',
                            'EntityId' => $this->itemTechId,
                            'Content' => str_replace(['<Id>', USER], [$assetId, $userName], $template),
                            'CreatedAt' => Carbon::now('UTC'),
                            'UpdatedAt' => Carbon::now('UTC')
                        ]);

                        $alertData = Alert::with('source')->where('AlertId', $alert->AlertId)
                            ->selectRaw('UserId ,AlertId,
                                ClientId ,AlertSourceTypeId,
                                EntityId AS EI ,IsRead ,Content,
                                AlertType,Status,UpdatedAt,CreatedAt')->first()->toArray();
                        ExportFiles::dispatch(TECHNOLOGY_ALERT, [], $this->userId, CREATE, $userId, $alertData);
                    } else {
                        array_push($this->alertsWithoutSocket, [
                            'ClientId' => $clientId,
                            'UserId' => $userId,
                            'AlertSourceTypeId' => $alertType,
                            'AlertType' => 'Change',
                            'EntityId' => $this->itemTechId,
                            'Content' => str_replace(['<Id>', USER], [$assetId, $userName], $template),
                            'CreatedAt' => Carbon::now('UTC'),
                            'UpdatedAt' => Carbon::now('UTC')
                        ]);
                    }
                }
            }
        }

        /**
         * this is executing if softwares are creating from cron job,
         * to create less load on DB and not fire socket on UI
         */
        if(!$this->socket) {
            DB::table('Alert')->insert($this->alertsWithoutSocket);
        }

    }
    public function getAlertType($type) {
        if ($type == CREATE) {
            $alertType = Alert::ITEM_ADDED;
        } elseif ($type == UPDATE_LOCATION) {
            $alertType = Alert::ASSET_LOCATION_CHANGE_PARTNER;
        } else {
            $alertType = Alert::ITEM_UPDATED;
        }
        return $alertType;
    }
    public function failed(Exception $e) {

        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
