<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Models\Alerts\Alert;
use App\Models\Alerts\Template;
use App\Models\Clients\ClientMessageLink;
use App\Models\Contract\ContractItemTech;
use App\Models\Message\MessageItemTech;
use App\Models\Technology\ItemTech;
use App\Services\v7\Messages;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class MessageAlertV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var int
     */
    protected $parentId;

    /**
     * @var int
     */
    protected $isPublic;

    /**
     * @var object
     */
    protected $user;

    /**
     * @var array
     */
    protected $params;

    /**
     * @var Messages
     */
    protected $message;

    /**
     * @var array
     */
    protected $req;

    /**
     * @var bool
     */
    protected $updateStatus;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($parentId, $isPublic, $sender, $params, $req, $updateStatus = false)
    {
        $this->parentId = $parentId;
        $this->isPublic = $isPublic;
        $this->user = $sender;
        $this->params = $params;
        $this->message = new Messages();
        $this->req = $req;
        $this->updateStatus = $updateStatus;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            if(!count($this->req['ItemTechId'])) {
                if($this->parentId) {
                    $templateDesc = Template::where('AlertSourceTypeId', Alert::REPLY_MSG_RECEIVED)->first()->TemplateDesc;
                    $sourceTypeId = Alert::REPLY_MSG_RECEIVED;
                } else {
                    $templateDesc = Template::where('AlertSourceTypeId', Alert::MSG_RECEIVED)->first()->TemplateDesc;
                    $sourceTypeId = Alert::MSG_RECEIVED;
                }
            } else {
                if($this->parentId) {
                    $templateDesc = Template::where('AlertSourceTypeId', Alert::REPLY_MESSAGE_ASSET)->first()->TemplateDesc;
                    $sourceTypeId = Alert::REPLY_MESSAGE_ASSET;
                } else {
                    $templateDesc = Template::where('AlertSourceTypeId', Alert::NEW_MESSAGE_ASSET)->first()->TemplateDesc;
                    $sourceTypeId = Alert::NEW_MESSAGE_ASSET;
                }
            }
            //if($this->isPublic == 0) {
                // update status false means new message is created
                // if new message created then send message to all users
                foreach($this->params as $param) {
                    if(count($this->req['ItemTechId'])) {
                        foreach($this->req['ItemTechId'] as $item) {
                            $messageItemTechId = MessageItemTech::where(['ClientMessageId' => $param['ClientMessageId'], 'ItemTechId' => $item])->first();
                            if(!$this->updateStatus) {
                                $tech = ItemTech::find($item);
                                $alertMsg = str_replace(['<User>', '<AssetId>'], [$this->user->FirstName.' '.$this->user->LastName, $tech->AssetId], $templateDesc);
                                if(sizeof($this->req['ContractId']) == 0 ){
                                    $this->createAlert($param, $sourceTypeId, $messageItemTechId->ClientMessageItemTechId, $alertMsg, $this->user);
                                } else{
                                    $this->validate($param,$item, $this->req['ContractId'],$sourceTypeId,$messageItemTechId->ClientMessageItemTechId, $alertMsg, $this->user);
                                }
                            } else {
                                $userIds = ClientMessageLink::where('ClientMessageId', $param['ClientMessageId'])->pluck('UserId');
                                $this->condition($messageItemTechId->ClientMessageItemTechId,$userIds);
                            }
                        }
                    } else {
                        if(!$this->updateStatus) {
                            $alertMsg = str_replace('<User>', $this->user->FirstName.' '.$this->user->LastName, $templateDesc);
                            $this->createAlert($param, $sourceTypeId, $param['ClientMessageId'], $alertMsg, $this->user);
                        } else {
                            $userIds = ClientMessageLink::where('ClientMessageId', $param['ClientMessageId'])->pluck('UserId');
                            $this->condition($param['ClientMessageId'],$userIds);
                        }
                    }
                }
            //}

            // if($this->isPublic == 1) {
            //     $this->req['SearchInput'] = '';
            //     $this->req['Paginate'] = false;
            //     $recipients = $this->message->getAction((object)$this->req, 'getRecipients', $this->user->UserId);
            //     // dd($recipients);
            //     if($this->updateStatus) {
            //         $userIds = ClientMessageLink::where('ClientMessageId', count($this->params) ? $this->params[0]['ClientMessageId'] : null)->pluck('UserId')->toArray();
            //         $recipients = array_filter($recipients, fn($el) => !in_array($el['UserId'], $userIds));
            //     }
            //     foreach($recipients as $rec) {
            //         if(count($this->req['ItemTechId'])) {
            //             foreach($this->req['ItemTechId'] as $item) {
            //                 $messageItemTechId = MessageItemTech::where(['ClientMessageId' => $this->params[0]['ClientMessageId'], 'ItemTechId' => $item])->first();
            //                 $tech = ItemTech::find($item);
            //                 $alertMsg = str_replace(['<User>', '<AssetId>'], [$this->user->FirstName.' '.$this->user->LastName, $tech->AssetId], $templateDesc);
            //                 // bugfix- abl-146
            //                 if(sizeof($this->req['ContractId']) == 0 ){
            //                     $this->createAlert($param, $sourceTypeId, $messageItemTechId->ClientMessageItemTechId, $alertMsg);
            //                     // dd('ladhfk');
            //                 } else{
            //                     dd('ladhfakdfjaskd');
            //                     $this->validate($param, $item, $this->req['ContractId'],$sourceTypeId,
            //                         $messageItemTechId->ClientMessageItemTechId, $alertMsg);
            //                 }
            //                 //$this->createAlert($param, $sourceTypeId, $messageItemTechId->ClientMessageItemTechId, $alertMsg);
            //             }
            //         } else {
            //             dd('test');
            //             $alertMsg = str_replace('<User>', $this->user->FirstName.' '.$this->user->LastName, $templateDesc);
            //             $this->createAlert($rec, $sourceTypeId,count($this->params) ? $this->params[0]['ClientMessageId'] : null, $alertMsg);
            //         }
            //     }
            // }
        } catch (\Exception $e) {
            Log::info($e->getTrace());
            Log::info($e->getMessage());
        }
    }

    /**
     * @param $entityId
     * @param $userIds
     * @return mixed
     */
    private function condition($entityId, $userIds ){
        return Alert::where(fn($q) => $q->where(['EntityId' => $entityId, 'AlertSourceTypeId' => Alert::MSG_RECEIVED])
            ->orWhere(['EntityId' => $entityId, 'AlertSourceTypeId' => Alert::REPLY_MSG_RECEIVED]))
            ->whereNotIn('UserId', $userIds)->update(['Status' => 'Deleted']);
    }

    /**
     * @param $param
     * @param $sourceTypeId
     * @param $entityId
     * @param $alertMsg
     * @return mixed
     */
    private function createAlert($param, $sourceTypeId, $entityId, $alertMsg = '', $sender)
    {
         $isAlertPerimssion = checkAlertsPermission($param['UserId'], SYSTEM_ALERTS);
         if($isAlertPerimssion) {
            $alert = Alert::create([
                'ClientId' => $param['ClientId'],
                'UserId' => $param['UserId'],
                'AlertSourceTypeId' => $sourceTypeId,
                'EntityId' => $entityId,
                'Content' => $alertMsg,
                'CreatedAt' => Carbon::now('UTC'),
                'UpdatedAt' => Carbon::now('UTC')
            ]);

            $alert = Alert::with('source')->where('AlertId', $alert->AlertId)->selectRaw('AlertId, EntityId, EntityId as EI, ClientId, UserId, AlertSourceTypeId, Content, IsRead, AlertType, CreatedAt')->first()->toArray();

            ExportFiles::dispatch(MESSAGE_ALERT, (object)['EntityId' => $entityId], $sender, ALERT, $param['UserId'], $alert);
         }
    }

    /**
     * @param $params
     * @param $asset
     * @param $contracts
     * @param $sourceTypeId
     * @param $entityId
     * @param $alertMsg
     * @return void
     */
    private function validate($params, $asset, $contracts, $sourceTypeId, $entityId, $alertMsg, $sender)
    {
        foreach($contracts as $contract){
            $validateAsset = ContractItemTech::where('ContractId', $contract)
                ->where('ItemTechId', $asset)
                ->where('ContractItemTechStatus',ContractItemTech::CONTRACTITEM_ACTIVE_STATUS)
                ->get()
                ->count();
            if($validateAsset > 0)
                $this->createAlert($params, $sourceTypeId,$entityId, $alertMsg, $sender);
        }
    }
}
