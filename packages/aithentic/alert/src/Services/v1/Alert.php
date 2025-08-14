<?php

namespace Aithentic\Alert\Services\v1;

use App\Jobs\v1\SystemAlert;
use App\Models\Alerts\Alert as Alerts;
use App\Models\Clients\ClientAlertConfig;
use App\Models\Contract\Contract;
use App\Models\Message\Message;
use App\Models\Message\MessagePublic;
use App\Models\NotificationMetaData;
use App\Models\OCS\TagClientLink;
use App\Models\Technology\BrandProductMaster;
use App\Models\Technology\ItemTech;
use Carbon\Carbon;

class Alert
{

    /**
     * get alerts data for dropdown in alrts setting from notificationmetadata table
     */
    public function getAlertDaysAccType($request)
    {
        try {
            return NotificationMetaData::whereIn('NotificationName', [
                                                    NotificationMetaData::CONTRACT_END_DAYS,
                                                    NotificationMetaData::CHANGE_NOTIFICATION,
                                                    NotificationMetaData::AUDIT_WARNING,
                                                    NotificationMetaData::AUDIT_INTERVAL
                                                ])->selectRaw('NotificationMetaDataId, NotificationValue, NotificationUom, NotificationName')
                                                ->get()->groupBy('NotificationName');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * get alerts
     */
    public function getAlerts($req)
    {
        //dd(auth('api')->user()->UserId);
        try {
            $alerts['System'] = $this->execution('System', $req->PageS);
            $alerts['Response'] = $this->execution('Response', $req->PageR);
            $alerts['Change'] =$this->execution('Change', $req->PageC);
            //dd($alerts);
            return $alerts;

        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * This used to execute Alert assets
     *
     * @param $req
     * @param $action
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    private function execution($action, $pag)
    {
        $clientId = auth('api')->user()->UserClientLink->ClientId;
        $alertConfig = ClientAlertConfig::where('clientId', $clientId)->first();
        $dateLowerLimit = now()->subDays($alertConfig->DaysChangeNotification);
        $dateUpperLimit = now();

        return Alerts::with('source')
            ->whereBetween('CreatedAt', [$dateLowerLimit, $dateUpperLimit])
            ->selectRaw('AlertId, AlertType, UserId, EntityId as EI, AlertSourceTypeId, Content, IsRead, CreatedAt')
            ->where(['AlertType' => $action, 'UserId' => auth('api')->user()->UserId])
            ->where('Status', '<>', 'Deleted')
            ->orderByDesc('AlertId')
            //->get()->toArray();
            ->paginate(Alerts::PAGE, ['*'], 'page', $pag);
    }


    /**
     * check if there is any unread message
     * if yes highlight message tab
     */
    public function checkUnreadMessage()
    {
        try {
            // $userId = auth('api')->user()->UserId;
            // $clientId = auth('api')->user()->userClientLink->ClientId;
            // //get list of users who chose me as partners
            // // it will be empty if logged in from end user
            // $clients = Contract::where('ClientIdTo', $clientId)
            //                         ->whereIn('ContractStatusId', [Contract::ACCEPTED, Contract::REACTIVATED, Contract::ACTIVE])
            //                         ->pluck('ClientIdFrom')->toArray(); //users who chose me as partner

            // $users = UserClientLink::whereIn('ClientId', $clients)->pluck('UserId')->toArray();
            // array_push($users, ...UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray()); //pushing the current logged in user+members
            // $deletedMsgs = \DB::table('ClientMessagePublic')->where(['UserId' => $userId, 'IsDeleted' => 1, 'InboxOrSent' => 'Inbox'])->pluck('ClientMessageLinkId')->toArray();

            // $messages = InboxView::where(fn($q) => $q->where(fn($q) => $q->where('UserIdTo', $userId)
            //                         ->where('IsPublic', InboxView::PRIVATE)
            //                         ->whereNotIn('ClientMessageLinkId', $deletedMsgs))
            //                         ->orWhere(fn($q) => $q->whereIn('UserIdTo', $users)
            //                         ->whereNotIn('ClientMessageLinkId', $deletedMsgs)
            //                         ->where('UserIdFrom', '<>', $userId)
            //                         ->where('IsPublic', InboxView::PUBLIC)))->pluck('ClientMessageLinkId')->toArray();

            $messages = Message::groupMessages(null)
                            ->flagDeleteRead('Inbox', auth('api')->user()->UserId)
                            ->selectRaw('ClientMessage.ClientMessageId,
                                ClientMessage.ClientId,
                                ClientMessage.UserId,
                                ClientMessageSubject,
                                ClientMessageDetail,
                                ClientMessage.IsPublic,
                                if(cm.IsFlaged is null or cm.IsFlaged = 0, 0, 1) Flag,
                                if(cm.IsRead is null or cm.IsRead = 0, 0, 1) IsRead,
                                ClientMessage.CreatedAt'
                            )->where(fn($q) => $q->where('cm.IsDeleted', 0)->orWhere('cm.IsDeleted', null))
                            ->groupByRaw('1,2,3,4,5,6,7,8,9')
                            ->pluck('ClientMessageId')->toArray();
            $readMessages = MessagePublic::whereIn('ClientMessageId', $messages)->where(['IsRead' => 1, 'UserId' => auth('api')->user()->UserId, 'InboxOrSent' => 'Inbox'])
                                ->where('IsDeleted', '<>', 1)
                                ->select('ClientMessageId')
                                ->distinct()
                                ->pluck('ClientMessageId')
                                ->toArray();
            return count($readMessages) >= count($messages) ? false : true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * update client alert settings
     */
    public function updateAlertSettings($req)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $attributes = $req->all();
            $attributes['ClientId'] = $clientId;
            $alertSetting = ClientAlertConfig::where('ClientId', $clientId)->first();
            //update auditdate to send audit warning
            if (!$alertSetting || ($alertSetting && $alertSetting->DaysAlertAuditInterval != $req->DaysAlertAuditInterval)) {
                $attributes['AuditDate'] = Carbon::now('UTC')->toDateString();
            } else {
                $attributes['AuditDate'] = $alertSetting->AuditDate;
            }
            if ($alertSetting && ($alertSetting->DaysChangeNotification > $req->DaysChangeNotification)){
                $dateLowerLimit = now()->subDays($alertSetting->DaysChangeNotification);
                $dateUpperLimit = now()->subDays($req->DaysChangeNotification);
                Alerts::where('UserId', auth('api')->user()->UserId)->whereBetween('CreatedAt', [$dateLowerLimit, $dateUpperLimit])->update(['IsRead' => Contract::READ]);
            }
            $AssetLimitNotification = [
                '','25','50','75','95'
            ];
            if(!in_array($attributes['AssetLimitNotification'], $AssetLimitNotification)){
                throw new \Exception(__('message.is_invalid',['name' => 'Asset limit value']));
            }
            return ClientAlertConfig::updateOrCreate(['ClientId' => $clientId], $attributes);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * read notification
     */
    public function readNotification($type, $all, $id)
    {
        try {
            if ($all === "true") {
                return Alerts::where(['UserId' => auth('api')->user()->UserId, 'AlertType' => $type])->update(['IsRead' => Contract::READ]);
            } else {
                return Alerts::where('AlertId', $id)->where('AlertType', $type)->update(['IsRead' => Contract::READ]);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * get alert setting
     */
    public function getAlertSetting($req)
    {
        try {
            return ClientAlertConfig::where('ClientId', auth('api')->user()->userClientLink->ClientId)->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * highlight bell icon
     */
    public function unreadNotification($req)
    {
        try {
            $clientId = auth('api')->user()->UserClientLink->ClientId;
            $alertConfig = ClientAlertConfig::where('clientId', $clientId)->first();
            $dateLowerLimit = now()->subDays($alertConfig->DaysChangeNotification);
            $dateUpperLimit = now();
            return Alerts::where(['UserId' => auth('api')->user()->UserId, 'IsRead' => 0])
                        ->whereBetween('CreatedAt', [$dateLowerLimit, $dateUpperLimit])
                        ->count();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * used to generate alerts during the create/delete subscription connector.
     */
    public function connectors($request)
    {
        try {
            $user = auth('api')->user();
            $productId = BrandProductMaster::find($request->BrandProductId)->ProductId;
            SystemAlert::dispatch(
                $user->userClientLink->ClientId,
                $user->UserId,
                Alerts::CONNECTOR,
                null,
                null,
                $request->Type.'||'.$productId.'||'.$request->BrandProductId.'||'.$request->IntegrationClientId
            );
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
