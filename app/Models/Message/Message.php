<?php

namespace App\Models\Message;

use App\Models\Clients\Client;
use App\Models\Clients\ClientMessage;
use App\Models\Company\CompanyClientLink;
use App\Models\Contract\Contract;
use App\Models\User\User;
use App\Models\User\UserRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use stdClass;

class Message extends Model
{
    /**
     * @var mixed
     */
    public $itemTechId = null;

    /**
     * @var string
     */
    protected $table = 'ClientMessage';

    /**
     * @var string
     */
    protected $primaryKey = 'ClientMessageId';

    /**
     * @var array
     */
    protected $fillable = [
        'ClientId',
        'UserId',
        'ClientMessageSubject',
        'ClientMessageDetail',
        'IsPublic',
        'ClientMessageStatus',
        'ParentClientMessageId',
        'CreatedAt'
    ];

    /**
     * @var array
     */
    protected $appends = [
        'permission',
        // 'partnertype',
        // 'companyname',
        // 'username',
        'useremail',
        'assets',
        'contracts',
        'lastmessage',
        'iscancelled'
    ];

    /**
     * @var array
     */
    protected $casts = [
        'CreatedAt' => 'datetime:Y-m-d H:i:s'
    ];

    /**
     * @var array
     */
    protected $hidden = [
        'ClientMessageDetail',
        'IsFlag',
    ];

    /**
     * @var string
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * @var string
     */
    const UPDATED_AT = 'UpdatedAt';

    /**
     * @var int
     */
    const PUBLIC = 1;

    /**
     * @var int
     */
    const PAGE_COUNT_10 = 10;

    /**
     * @var int
     */
    const LIMIT = 40;

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function messagelink()
    {
        return $this->hasMany(MessageLink::class, 'ClientMessageId');
    }

    private function inboxMessages($itemTechId)
    {
        //get current loggedin clientid
        $clientId = auth('api')->user()->userClientLink->ClientId;
        //get current loggedin roleid
        $roleId = auth('api')->user()->userClientLink->userClient->RoleId;

        $contracts = Contract::where('ClientIdFrom', $clientId)->orWhere('ClientIdTo', $clientId)->distinct()->pluck('ContractId')->toArray();

        //get sender clientid in case of manufacturer
        $clients = Contract::whereIn('ContractStatusId', [Contract::ACCEPTED, Contract::REACTIVATED, Contract::ACTIVE])
            ->selectRaw('(CASE WHEN ClientIdFrom = ? THEN ClientIdTo WHEN ClientIdTo = ? THEN ClientIdFrom END) as ClientId', [$clientId, $clientId])
            ->pluck('ClientId')->toArray();

        // get those clientmessageids which have already been shown
        // need to remove these ids as multiple recipeints could have been selected while sending messages
        //eg if user A, B was selected and message was public then, if A's message is shown then don't show B's message 
        $clientMessageId = ClientMessage::join('ClientMessageLink as cml', 'cml.ClientMessageId', '=', 'ClientMessage.ClientMessageId')
            ->where(
                fn ($q) =>
                $q->where('cml.UserId', auth('api')->user()->UserId)
            )->pluck('cml.ClientMessageId')->toArray();

        // get all userids in case of manufacturer to find emails and show only those who have been chosen as partner contact 
        //$userIds = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
        $email = auth('api')->user()->Email;

        $partnerMessages = [];
        // if($roleId != ClientRole::ENDUSER) {
        $partnerMessages = ClientMessage::whereNotIn('ClientMessage.ClientMessageId', $clientMessageId)
            ->join('ClientMessageContract as cm', 'ClientMessage.ClientMessageId', '=', 'cm.ClientMessageId')
            ->join('Contract as c', 'c.ContractId', '=', 'cm.ContractId')
            ->join('Partner as p', 'p.ClientId', '=', 'ClientMessage.ClientId')
            ->join('PartnerContact as pc', 'pc.PartnerId', '=', 'p.PartnerId')
            ->join('Client as cl', 'cl.ClientId', '=', DB::raw('CASE WHEN c.ClientIdFrom = ' . $clientId . ' THEN c.ClientIdTo WHEN c.ClientIdTo = ' . $clientId . ' THEN c.ClientIdFrom END'))
            ->join('UserRole as ur', 'cl.RoleId', '=', 'ur.UserRoleId')
            // ->when(!$itemTechId, fn($q) => $q->join('ContractLog as cl', 'cl.ContractId', '=', 'c.ContractId'))
            ->join('CompanyContact as cc', 'cc.CompanyContactId', '=', 'pc.CompanyContactId')
            ->whereIn('ClientMessage.ClientId', $clients)
            ->where('ClientMessage.IsPublic', ClientMessage::PUBLIC)
            ->where('pc.Status', '<>', 'Deleted')
            ->where(fn ($q) => $q->where('c.ClientIdTo', $clientId)->orWhere('c.ClientIdFrom', $clientId))
            ->where(fn ($q) => $q->where('cc.ContactEmail', $email)->whereIn('ur.UserRoleId', [UserRole::ADMIN, UserRole::ENDUSERSUBSCRIBER, UserRole::MANUADMIN, UserRole::MANUSUBSCRIBER, UserRole::SUPPLIERADMIN, UserRole::SUPPLIERSUBSCRIBER, UserRole::SUPPORTADMIN, UserRole::SUPPORTSUBSCRIBER], 'or'))
            ->when(
                !$itemTechId,
                fn ($q) => /*$q->where('cl.ContractStatusId', Contract::ACTIVE)*/
                //->whereColumn('ClientMessage.CreatedAt', '>=', 'cl.CreatedAt')
                $q->whereDate('ClientMessage.CreatedAt', '>=', auth('api')->user()->CreatedAt)
                    ->whereColumn('ClientMessage.CreatedAt', '>=', 'pc.CreatedAt')
            )
            ->pluck('ClientMessage.ClientMessageId')->toArray();
        // $partnerMessages = $partnerMessages->where('IsPublic', '1')
        //                         ->where('ClientIdTo', $clientId)
        //                         ->where('ContactEmail', $email)->pluck('ClientMessageId')->toArray();
        // } else {
        //     $partnerMessages = ClientMessage::whereNotIn('ClientMessage.ClientMessageId', $clientMessageId)
        //                     ->join('ClientMessageContract as cm', fn($q) => $q->on('ClientMessage.ClientMessageId', '=', 'cm.ClientMessageId')->whereIn('cm.ContractId', $contracts))
        //                     ->join('Contract as c', 'c.ContractId', '=', 'cm.ContractId')
        //                     ->join('Partner as p', 'p.ClientId', '=', 'ClientMessage.ClientId')
        //                     ->join('PartnerContact as pc', 'pc.PartnerId', '=', 'p.PartnerId')
        //                     // ->when(!$itemTechId, fn($q) => $q->join('ContractLog as cl', 'cl.ContractId', '=', 'c.ContractId'))
        //                     ->join('CompanyContact as cc', 'cc.CompanyContactId', '=', 'pc.CompanyContactId')
        //                     ->whereIn('ClientMessage.ClientId', $clients)
        //                     ->where('ClientMessage.IsPublic', '1')
        //                     ->where('c.ClientIdFrom', $clientId)
        //                     ->where('cc.ContactEmail', $email)
        //                     ->when(!$itemTechId, fn($q) => /*$q->where('cl.ContractStatusId', Contract::ACTIVE)*/
        //                                                 // ->whereColumn('ClientMessage.CreatedAt', '>=', 'cl.CreatedAt')
        //                                                $q->whereDate('ClientMessage.CreatedAt', '>=', auth('api')->user()->CreatedAt)
        //                     )
        //                     ->pluck('ClientMessage.ClientMessageId')->toArray();
        //     // $partnerMessages = $partnerMessages->where('IsPublic', '1')->pluck('ClientMessageId')->toArray();
        // }

        //remove messages sent by me
        $sentByMe = ClientMessage::where('UserId', auth('api')->user()->UserId)->pluck('ClientMessageId');
        $teamMessages = ClientMessage::whereNotIn('ClientMessageId', $clientMessageId)
            ->whereNotIn('ClientMessageId', $sentByMe)
            ->when(!$itemTechId, fn ($q) => $q->where('ClientMessage.CreatedAt', '>=', auth('api')->user()->CreatedAt))
            ->where('ClientId', $clientId)
            ->where('IsPublic', 1)
            ->pluck('ClientMessage.ClientMessageId')->toArray();
        //Send to Admin and Subscriber
        // $adminMessaages = ClientMessage::where('ClientMessageId', )

        return [
            'teamMessages' => $teamMessages,
            'partnerMessages' => $partnerMessages
        ];
    }

    /**
     * Scope a query to only include private messages.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeGroupMessages($query, $itemTechId)
    {
        $messagesData = $this->inboxMessages($itemTechId);
        // dd($messagesData);
        return $query->join('ClientMessageLink as cml', 'cml.ClientMessageId', '=', 'ClientMessage.ClientMessageId')
            ->leftJoin('ClientMessageItemTech as mit', 'mit.ClientMessageId', '=', 'ClientMessage.ClientMessageId')
            ->when(!is_null($itemTechId), fn ($q) => $q->where('mit.ItemTechId', $itemTechId))
            ->where(
                fn ($q) =>
                $q->where('cml.UserId', auth('api')->user()->UserId)
                    ->orWhere(
                        fn ($q) =>
                        $q->whereIn('ClientMessage.ClientMessageId', $messagesData['partnerMessages'])
                    )->orWhere(
                        fn ($q) =>
                        $q->whereIn('ClientMessage.ClientMessageId', $messagesData['teamMessages'])
                    )
            );
    }

    /**
     * check if user can change status of message (private/public)
     */
    public function getPermissionAttribute()
    {
        if (auth('api')->user()) {
            $users = $this->messagelink->pluck('UserId')->toArray();
            if (in_array(auth('api')->user()->UserId, $users) || auth('api')->user()->UserId == $this->UserId) {
                return true;
            }
            return false;
        }
        return false;
    }

    /**
     * get iscancelled to check if this message is related to cancel contract
     */
    public function getIscancelledAttribute()
    {
        $data = MessageContract::where(['ClientMessageId' => $this->ClientMessageId, 'MessageType' => 'CancelRequest'])->first();
        return $data ? true : false;
    }

    /**
     * get company name of sender
     */
    public function getCompanynameAttribute()
    {
        $company = CompanyClientLink::join('Company as c', 'c.CompanyId', '=', 'CompanyClientLink.CompanyId')
            ->where('CompanyClientLink.ClientId', $this->ClientId)
            ->select('c.CompanyName')
            ->first();
        return $company ? $company->CompanyName : null;
    }

    /**
     * get sender name
     */
    public function getUsernameAttribute()
    {
        $user = User::find($this->UserId);
        return $user ? $user->FirstName . ' ' . $user->LastName : null;
    }

    /**
     * get sender email
     */
    public function getUseremailAttribute()
    {
        $user = User::find($this->UserId);
        return $user ? $user->Email : null;
    }

    /**
     * get isflag, delete, read
     */
    public function scopeFlagDeleteRead($query, $inboxOrSent = null, $userId = null)
    {
        return $query->leftjoin('ClientMessagePublic as cm', function ($q) use ($inboxOrSent, $userId) {
            $q->on('cm.ClientMessageId', '=', 'ClientMessage.ClientMessageId')
                ->where(['InboxOrSent' => $inboxOrSent, 'cm.UserId' => $userId]);
        });
    }

    /**
     * get assets
     */
    public function getAssetsAttribute()
    {
        return MessageItemTech::join('ItemTech as it', 'it.ItemTechId', '=', 'ClientMessageItemTech.ItemTechId')
            ->where('ClientMessageId', $this->ClientMessageId)
            ->select('it.ItemTechId', 'it.AssetId')->get();
    }

    /**
     * get contracts
     */
    public function getContractsAttribute()
    {
        $companyId = auth('api')->user() ? auth('api')->user()->userClientLink->CompanyId : 0;
        return MessageContract::join('Contract as c', 'c.ContractId', '=', 'ClientMessageContract.ContractId')
            ->join('Company as com', fn ($q) => $q->on('com.CompanyId', '=', DB::raw('(case when c.CompanyIdFrom = ' . $companyId . ' then c.CompanyIdTo else c.CompanyIdFrom end)')))
            ->where('ClientMessageId', $this->ClientMessageId)
            ->select('c.ContractId', 'c.ContractIdReference', 'com.CompanyName')->get();
    }

    /**
     * get partner type
     */
    public function getPartnertypeAttribute()
    {
        $partnerType = Client::join('ClientRole as c', 'c.ClientRoleId', '=', 'Client.RoleId')
            ->where('Client.ClientId', $this->ClientId)
            ->select('c.ClientRoleName')
            ->first();

        return $partnerType ? $partnerType->ClientRoleName : null;
    }

    /**
     * retrieve last message
     */
    public function getLastmessageAttribute()
    {
        return $this->ClientMessageDetail;
    }

    /**
     * filter listing according to partner
     */
    public function scopeFilterPartner($query, $partnerType)
    {
        if (count($partnerType)) {
            $query->join('Client', 'Client.ClientId', '=', 'ClientMessage.ClientId')
                ->join('ClientRole as cr', 'cr.ClientRoleId', '=', 'Client.RoleId')
                ->whereIn('cr.ClientRoleName', $partnerType);
        }
    }

    /**
     * search data inbox
     */
    public function scopeSearchInbox($query, $searchInput = null)
    {
        $query->join('User as u', 'u.UserId', '=', 'ClientMessage.UserId')
            ->join('CompanyClientLink as ccl', 'ccl.ClientId', '=', 'ClientMessage.ClientId')
            ->join('Company as c', 'c.CompanyId', '=', 'ccl.CompanyId')
            // ->join('Client', 'Client.ClientId', '=', 'ClientMessage.ClientId')
            // ->join('ClientRole as cr', 'cr.ClientRoleId', '=', 'Client.RoleId')
            ->when($searchInput, function ($query) use ($searchInput) {
                $query->where(fn ($q) => $q->whereRaw('concat(u.FirstName, " ", u.LastName) like ?', ["%{$searchInput}%"])
                    ->orWhereRaw('ClientMessage.ClientMessageSubject like ?', ["%{$searchInput}%"]));
            });
    }

    /**
     * search data sent
     */
    public function scopeSearchSent($query, $searchInput = null)
    {
         if ($searchInput != null) {
            $query->whereHas(
                'messagelink.user',
                fn ($q) => $q->where(fn ($q) => $q->whereRaw('concat(FirstName, " ", LastName) like ?', ["%{$searchInput}%"])
                    ->orWhere('ClientMessage.ClientMessageSubject', 'like', "%{$searchInput}%"))
            );
         }
    }

    /**
     * get message details
     */
    public function getDetails($itemTechId)
    {
        if (!$this->ParentClientMessageId) {
            $userData = new stdClass;
            $user = User::find($this->UserId);
            $messageLink = MessageLink::where('ClientMessageId', $this->ClientMessageId)->pluck('UserId')->toArray();
            if ($this->UserId == auth('api')->user()->UserId || ($this->UserId != auth('api')->user()->UserId && in_array(auth('api')->user()->UserId, $messageLink)) || ($this->UserId != auth('api')->user()->UserId && $this->IsPublic == 1)) {
                $userData->Sender = $this->UserId == auth('api')->user()->UserId ? 'You' : $user->FirstName . ' ' . $user->LastName;
                $userData->Email = $user->Email;
                $userData->Details = $this->ClientMessageDetail;
                $userData->Created = date_format($this->CreatedAt, 'Y-m-d H:i:s');
                $userData->CompanyName = CompanyClientLink::where('CompanyClientLink.ClientId', $this->ClientId)->join('Company as c', 'c.CompanyId', '=', 'CompanyClientLink.CompanyId')->first()->CompanyName;
            }
            return array($userData);
        } else {
            return $this->findParentMessage($this->ParentClientMessageId, $this->ClientMessageId, $this->ClientId, $this->UserId, $this->ClientMessageDetail, $this->IsPublic, date_format($this->CreatedAt, 'Y-m-d H:i:s'), $itemTechId);
        }
    }

    private function findParentMessage($parentMessageId, $clientMessageId, $clientId, $userId, $details, $public, $time, $itemTechId)
    {
        $message = Message::find($parentMessageId);
        $messageLink = MessageLink::where('ClientMessageId', $clientMessageId)->pluck('UserId')->toArray();
        //$itemTech = MessageItemTech::where('ClientMessageId', $clientMessageId)->pluck('ItemTechId')->toArray();
        if ($parentMessageId != null)
            $finalData = $this->findParentMessage($message->ParentClientMessageId, $message->ClientMessageId, $message->ClientId, $message->UserId, $message->ClientMessageDetail, $message->IsPublic, date_format($message->CreatedAt, 'Y-m-d H:i:s'), $itemTechId);
        $userData = new stdClass;
        $user = User::find($userId);
        // if((($userId == auth('api')->user()->UserId || ($userId != auth('api')->user()->UserId && in_array(auth('api')->user()->UserId, $messageLink)) || ($userId != auth('api')->user()->UserId && $public == 1)) && $itemTechId && in_array($itemTechId, $itemTech)) || (($userId == auth('api')->user()->UserId || ($userId != auth('api')->user()->UserId && in_array(auth('api')->user()->UserId, $messageLink)) || ($userId != auth('api')->user()->UserId && $public == 1)) && !$itemTechId && !count($itemTech))) {
        if ($userId == auth('api')->user()->UserId || ($userId != auth('api')->user()->UserId && in_array(auth('api')->user()->UserId, $messageLink)) || ($userId != auth('api')->user()->UserId && $public == 1)) {
            $userData->Sender = $userId == auth('api')->user()->UserId ? 'You' : $user->FirstName . ' ' . $user->LastName;
            $userData->Email = $user->Email;
            $userData->Details = $details;
            $userData->Created = $time;
            $userData->CompanyName = CompanyClientLink::where('CompanyClientLink.ClientId', $clientId)->join('Company as c', 'c.CompanyId', '=', 'CompanyClientLink.CompanyId')->first()->CompanyName;
        }
        if (isset($finalData)) {
            if (count((array)$userData)) {
                array_push($finalData, $userData);
            }
            return $finalData;
        } else {
            if (count((array)$userData))
                return array($userData);
            return array();
        }
    }
}
