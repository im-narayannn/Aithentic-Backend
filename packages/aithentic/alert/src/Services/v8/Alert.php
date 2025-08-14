<?php

namespace Aithentic\Alert\Services\v8;

use App\Jobs\v8\SystemAlert;
use App\Models\Alerts\Alert as Alerts;
use App\Models\Clients\ClientAlertConfig;
use App\Models\Contract\Contract;
use App\Models\Message\Message;
use App\Models\Message\MessagePublic;
use App\Models\NotificationMetaData;
use App\Models\Technology\BrandProductMaster;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class Alert
{

    /**
     * get alerts data for dropdown in alrts setting from notificationmetadata table
     */
    public function getAlertDaysAccType()
    {
        try {
            return NotificationMetaData::whereIn(
                'NotificationName',
                [
                    NotificationMetaData::CONTRACT_END_DAYS,
                    NotificationMetaData::CHANGE_NOTIFICATION,
                    NotificationMetaData::AUDIT_WARNING,
                    NotificationMetaData::AUDIT_INTERVAL
                ]
            )
                ->selectRaw(
                    'NotificationMetaDataId, ' .
                        'NotificationValue, ' .
                        'NotificationUom, ' .
                        'NotificationName'
                )
                ->get()
                ->groupBy('NotificationName');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * get alerts
     */
    public function getAlerts($req)
    {
        try {
            if(isset($req->Type) && $req->Type) {
                return $this->execution($req->Type, $req->Page);
            } else {
                $alerts['System'] = $this->execution('System', $req->PageS);
                $alerts['Response'] = $this->execution('Response', $req->PageR);
                $alerts['Change'] = $this->execution('Change', $req->PageC);
            }
            return $alerts;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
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

        // Define encrypted connectors (can be a constant)
        $encryptedConnectors = [
            "M365" => "MS"
        ];

        // Fetch AlertTemplate description for CONNECTOR_ENCRYPTION
        $templateDesc = DB::table('AlertTemplate')
            ->where('AlertSourceTypeId', Alerts::CONNECTOR)
            ->where('AlertTemplateId', Alerts::CONNECTOR_ENCRYPTION)
            ->value('TemplateDesc');

        // Preprocess templates for replacements
        $templates = [];
        foreach ($encryptedConnectors as $connectorName => $prefix) {
            $replacements = [
                '<ConnectorName>' => $connectorName,
                '<prefix>' => $prefix
            ];
            $templates[] = [
                'template' => str_replace(array_keys($replacements), array_values($replacements), $templateDesc),
                'connectorName' => $connectorName
            ];
        }

        $alerts = Alerts::with('source')
            ->whereBetween(
                'CreatedAt',
                [$dateLowerLimit, $dateUpperLimit]
            )
            ->selectRaw(
                'AlertId, ' .
                    'AlertType, ' .
                    'UserId, ' .
                    'EntityId as EI, ' .
                    'AlertSourceTypeId, ' .
                    'Content, ' .
                    'IsRead, ' .
                    'CreatedAt'
            )
            ->where([
                'AlertType' => $action,
                'UserId' => auth('api')->user()->UserId
            ])
            ->where('Status', '<>', 'Deleted')
            ->orderByDesc('AlertId')
            ->paginate(
                Alerts::PAGE,
                ['*'],
                'page',
                $pag
            );

            // Process each alert for encryption assignment
            foreach ($alerts as $alert) {
                if ($alert->AlertSourceTypeId == Alerts::CONNECTOR) {
                    foreach ($templates as $template) {
                        if ($template['template'] === $alert->Content) {
                            $alert->Encryption = $template['connectorName'];
                            break; // Stop checking once a match is found
                        }
                    }
                }
            }
            return $alerts;
    }


    /**
     * check if there is any unread message
     * if yes highlight message tab
     */
    public function checkUnreadMessage()
    {
        try {
            $messages = Message::groupMessages(null)
                ->flagDeleteRead('Inbox', auth('api')->user()->UserId)
                ->selectRaw(
                    'ClientMessage.ClientMessageId, ' .
                        'ClientMessage.ClientId, ' .
                        'ClientMessage.UserId, ' .
                        'ClientMessageSubject, ' .
                        'ClientMessageDetail, ' .
                        'ClientMessage.IsPublic, ' .
                        'IF(cm.IsFlaged IS NULL OR cm.IsFlaged = 0, 0, 1) AS Flag, ' .
                        'IF(cm.IsRead IS NULL OR cm.IsRead = 0, 0, 1) AS IsRead, ' .
                        'ClientMessage.CreatedAt'
                )
                ->where(fn($q) => $q->where('cm.IsDeleted', 0)
                    ->orWhere('cm.IsDeleted', null))
                ->groupByRaw(
                    '1, 2, 3, 4, 5, 6, 7, 8, 9'
                )
                ->pluck('ClientMessageId')
                ->toArray();

            $readMessages = MessagePublic::whereIn('ClientMessageId', $messages)
                ->where([
                    'IsRead' => 1,
                    'UserId' => auth('api')->user()->UserId,
                    'InboxOrSent' => 'Inbox'
                ])
                ->where('IsDeleted', '<>', 1)
                ->select('ClientMessageId')
                ->distinct()
                ->pluck('ClientMessageId')
                ->toArray();

            return count($readMessages) >= count($messages) ? false : true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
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

            // Update audit date to send audit warning
            if (
                !$alertSetting ||
                ($alertSetting && $alertSetting->DaysAlertAuditInterval != $req->DaysAlertAuditInterval)
            ) {
                $attributes['AuditDate'] = Carbon::now('UTC')->toDateString();
            } else {
                $attributes['AuditDate'] = $alertSetting->AuditDate;
            }

            if ($alertSetting && ($alertSetting->DaysChangeNotification > $req->DaysChangeNotification)) {
                $dateLowerLimit = now()->subDays($alertSetting->DaysChangeNotification);
                $dateUpperLimit = now()->subDays($req->DaysChangeNotification);

                Alerts::where('UserId', auth('api')->user()->UserId)
                    ->whereBetween('CreatedAt', [$dateLowerLimit, $dateUpperLimit])
                    ->update(['IsRead' => Contract::READ]);
            }

            $assetLimitNotification = [
                '',
                '25',
                '50',
                '75',
                '95'
            ];

            if (!in_array($attributes['AssetLimitNotification'], $assetLimitNotification)) {
                throw new \Exception(__('message.is_invalid', ['name' => 'Asset limit value'])); //NOSONAR
            }

            return ClientAlertConfig::updateOrCreate(['ClientId' => $clientId], $attributes);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * read notification
     */
    public function readNotification($type, $all, $id)
    {
        try {
            $userId = auth('api')->user()->UserId;

            if ($all === "true") {
                return Alerts::where([
                    'UserId' => $userId,
                    'AlertType' => $type
                ])
                    ->update(['IsRead' => Contract::READ]);
            } else {
                return Alerts::where('AlertId', $id)
                    ->where('AlertType', $type)
                    ->update(['IsRead' => Contract::READ]);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get alert setting
     */
    public function getAlertSetting()
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;

            return ClientAlertConfig::where('ClientId', $clientId)
                ->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * highlight bell icon
     */
    public function unreadNotification()
    {
        try {
            $user = auth('api')->user();
            $clientId = $user->UserClientLink->ClientId;
            $alertConfig = ClientAlertConfig::where('clientId', $clientId)->first();
            $dateLowerLimit = now()->subDays($alertConfig->DaysChangeNotification);
            $dateUpperLimit = now();
            return Alerts::where([
                'UserId' => $user->UserId,
                'IsRead' => 0
            ])
                ->whereBetween('CreatedAt', [$dateLowerLimit, $dateUpperLimit])
                ->count();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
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
                $request->Type . '||' . $productId . '||' . $request->BrandProductId
            );
            getHelperFunctions()->logEmailSent('alertSourceType-connectors', $user->userClientLink->ClientId, null);

            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
