<?php

namespace App\Services\v1;

use App\Jobs\v1\GetMessageRecipients;
use App\Jobs\v1\MessageAlert;
use App\Models\{
    Contract\Contract,
    Message\Message,
    Message\MessageInboxView,
    Message\MessageLink,
    Technology\ItemTech,
    User\User,
    User\UserClientLink,
};
use App\Models\Clients\Client;
use App\Models\Clients\ClientMessage;
use App\Models\Clients\ClientRole;
use App\Models\Company\CompanyContact;
use App\Models\Message\MessageContract;
use App\Models\Message\MessageItemTech;
use App\Models\Message\MessagePublic;
use App\Models\Partner\Partner;
use App\Models\Partner\PartnerContact;
use App\Models\User\UserRole;
use Carbon\Carbon;
use Exception;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class Messages
{
    /**
     * @var string
     */
    protected $orderBy = 'DESC';

    /**
     * @var string
     */
    protected $action = '';

    /**
     * @var \App\Services\TeamMember
     */
    protected $teamMember;

    /**
     * @var object
     */
    protected $user;

    /**
     * @var int
     */
    protected $userId;

    /**
     * @var int
     */
    protected $clientId;

    /**
     * @var object
     */
    protected $client;

    /**
     * @var array
     */
    protected $messages = [];

    /**
     * @var object
     */
    protected $query;

    /**
     * @var array
     */
    protected $filters = [];

    public function __construct()
    {
        $this->user = auth('api')->user();
        $this->userId = $this->user ? $this->user->UserId : $this->user;
        $this->clientId = $this->user ? $this->user->userClientLink->ClientId : $this->user;
        $this->client = $this->user ? $this->user->userClientLink->userClient : $this->user;
        $this->roleId = $this->user ? $this->user->userClientLink->userClient->RoleId : $this->user;

        $this->teamMember = new TeamMember;
    }

    public function getAction($request, $action, $userId = null)
    {
        switch ($action) {
            case "getAssets":
                return $this->getAssets($request);
            case "getContracts":
                return $this->getContracts($request);
            case "getRecipients":
                return $this->getRecipients($request, $this->clientId, $userId);
            case "composeReplyMessage":
                return $this->composeReplyMessage($request);
            case "inbox":
                return $this->inboxMessagesList($request);
            case "sent":
                return $this->sentMessagesList($request);
            case "sendInvitationEmail":
                return $this->sendInvitationEmail($request);
        }
    }

    /**
     * asset id dropdown
     */
    private function getAssets($request)
    {
        try {
            if ($this->roleId == ClientRole::ENDUSER) {
                if (count($request->ContractId)) {
                    $filterAccContract = Contract::leftJoin('ContractItemTech as cit', 'cit.ContractId', '=', 'Contract.ContractId')
                        ->whereIn('ContractStatusId', [Contract::REACTIVATED, Contract::ACTIVE])
                        ->whereIn('Contract.ContractId', $request->ContractId)
                        ->pluck('ItemTechId')->toArray();
                    $assets = ItemTech::whereIn('ItemTechId', $filterAccContract)
                        ->when($request->filled('SearchInput'), fn ($q) => $q->where('AssetId', 'like', "%{$request->SearchInput}%"))
                        ->select('AssetId', 'ItemTechId')
                        ->paginate(Contract::PAGE);
                    // $assets = $request->Paginate ? $assets->paginate(Contract::PAGE) : $assets->get();
                } else {
                    $assets = ItemTech::join('LifeCycleStatus as ls', 'ls.LifeCycleStatusId', '=', 'ItemTech.LifeCycleStatusId')
                        ->whereNotIn('ls.LifeCycleStatusName', [ItemTech::DISPOSEDNAME, ItemTech::NOTREQUIRED])
                        ->when($request->filled('SearchInput'), fn ($q) => $q->where('AssetId', 'like', "%{$request->SearchInput}%"))
                        ->where('ItemTech.ClientId', $this->clientId)
                        ->select('AssetId', 'ItemTechId')
                        ->paginate(Contract::PAGE);
                    // $assets = $request->Paginate ? $assets->paginate(Contract::PAGE) : $assets->get();
                }
            } else {
                $filterAccContract = Contract::leftjoin('ContractItemTech as cit', 'cit.ContractId', '=', 'Contract.ContractId')
                    ->whereIn('ContractStatusId', [Contract::REACTIVATED, Contract::ACTIVE])
                    ->when(
                        count($request->ContractId),
                        fn ($q) => $q->whereIn('Contract.ContractId', $request->ContractId),
                        fn ($q) => $q->where(
                            fn ($q) => $q->where('ClientIdTo', $this->clientId)
                                ->orWhere('ClientIdFrom', $this->clientId)
                        )
                    )->pluck('ItemTechId')->toArray();
                $assets = ItemTech::whereIn('ItemTechId', $filterAccContract)
                    ->when($request->filled('SearchInput'), fn ($q) => $q->where('AssetId', 'like', "%{$request->SearchInput}%"))
                    ->select('AssetId', 'ItemTechId')
                    ->orderBy('AssetId', 'asc')
                    ->paginate(Contract::PAGE);
                // $assets = $request->Paginate ? $assets->paginate(Contract::PAGE) : $assets->get();
            }
            return $assets;
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    /**
     * contract id dropdown
     */
    private function getContracts($request)
    {
        try {
            return Contract::leftJoin('ContractItemTech as cit', 'cit.ContractId', '=', 'Contract.ContractId')
                ->leftJoin('Company as com', fn ($q) => $q->on('com.CompanyId', '=', DB::raw('(case when Contract.CompanyIdFrom = ' . auth('api')->user()->userClientLink->CompanyId . ' then Contract.CompanyIdTo else Contract.CompanyIdFrom end)')))
                ->whereIn('Contract.ContractStatusId', [Contract::REACTIVATED, Contract::ACTIVE])
                ->where(fn ($q) => $q->where('ClientIdTo', $this->clientId)->orWhere('ClientIdFrom', $this->clientId))
                ->when(count($request->ItemTechId), fn ($q) => $q->whereIn('cit.ItemTechId', $request->ItemTechId))
                ->when($request->filled('SearchInput'), fn ($q) => $q->where('Contract.ContractIdReference', 'like', "%{$request->SearchInput}%"))
                //->select('Contract.ContractIdReference', 'Contract.ContractId', 'ContractStatusId')
                ->select('Contract.ContractIdReference', 'Contract.ContractId', 'ContractStatusId', 'com.CompanyName')
                ->distinct()->paginate(Contract::PAGE);
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    /**
     * get list of recipients
     * recipients will consist of partners and members
     */
    private function getRecipients($request, $clientId, $userId)
    {
        try {
            $userIds = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
            $users = User::whereIn('User.UserId', $userIds)
                ->join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
                ->join('Company as c', 'c.CompanyId', '=', 'ucl.CompanyId')
                ->where('User.UserId', '<>', $userId ? $userId : auth('api')->user()->UserId)
                ->where('UserStatus', '<>', 'Deleted')
                ->selectRaw('User.UserId, User.UserStatus, Email, concat(FirstName, " ", Lastname) as UserName, c.CompanyName, ucl.ClientId')
                ->when($request->SearchInput != '' && $request->SearchInput != null, fn ($q) => $q->where('Email', 'like', "%{$request->SearchInput}%"))
                ->get()->makeHidden(['companytimezone', 'tzapplied', 'timezone'])->toArray();
            $clients = Contract::whereIn('ContractStatusId', [Contract::REACTIVATED, Contract::ACTIVE])
                ->whereIn('ContractId', $request->ContractId)
                ->selectRaw('(CASE WHEN ClientIdFrom = ? THEN ClientIdTo WHEN ClientIdTo = ? THEN ClientIdFrom END) as ClientId', [$clientId, $clientId])
                ->get()->pluck('ClientId')->toArray(); //users who chose me as partner
            $res = $this->getPartnerContacts($clients, $clientId, $request->SearchInput, $request->ContractId, $users);
            usort($res, fn($a, $b) => strcmp(strtolower($a['UserName']), strtolower($b['UserName'])));
            if (!$request->Paginate) {
                return $res;
            } else {
                $paginator = new LengthAwarePaginator(array_slice($res, Contract::PAGE * ($request->page - 1), Contract::PAGE), count($res), Contract::PAGE, $request->page);
                return $paginator;
            }
            // return $users->skip(($request->page-1)*ItemTech::PAGE_COUNT_10)->take($request->page*ItemTech::PAGE_COUNT_10);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getPartnerContacts($clients, $clientId, $searchInput, $contractId, $users)
    {
        try {
            $partnerIds = UserClientLink::whereIn('ClientId', $clients)->pluck('UserId')->toArray();
            $partners = User::whereIn('User.UserId', $partnerIds)
                ->join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
                ->join('Company as c', 'c.CompanyId', '=', 'ucl.CompanyId')
                ->selectRaw('User.UserId, Email, concat(FirstName, " ", Lastname) as UserName, c.CompanyName, ucl.ClientId, User.UserStatus')
                ->where('UserStatus', '<>', 'Deleted')
                ->when(!is_null($searchInput), fn ($q) => $q->where('Email', 'like', "%{$searchInput}%"))
                ->get()->makeHidden(['companytimezone', 'tzapplied', 'timezone'])->toArray();
            $companyContacts = Partner::where(['Partner.ClientId' => $clientId, 'Partner.Status' => ACTIVE])
                                    ->join('Contract as co', fn($q) => $q->on('co.CompanyIdTo', 'Partner.CompanyId')->orOn('co.CompanyIdFrom', 'Partner.CompanyId'))
                                    ->join('ContractType as ct', fn($q) => $q->on('ct.ContractTypeId', 'co.ContractTypeId')->on(fn($q) => $q->on('ct.ClientRoleIdFrom', 'Partner.RoleId')->orOn('ct.ClientRoleIdTo', 'Partner.RoleId')))
                                    ->join('PartnerContact as pc', 'pc.PartnerId', 'Partner.PartnerId')
                                    ->join('CompanyContact as cc', 'cc.CompanyContactId', 'pc.CompanyContactId')
                                    ->leftJoin('Company as c', 'c.CompanyId', 'cc.CompanyId')
                                    ->whereIn('co.ContractStatusId', [Contract::REACTIVATED, Contract::ACTIVE])
                                    ->whereIn('co.ContractId', $contractId)
                                    ->where('pc.Status', ACTIVE)
                                    ->where('cc.Status', ACTIVE)
                                    ->whereNotNull('ContactEmail')
                                    // keeping userid/clientid null because in next line we are matching user againt email, if not found it means it is null 
                                    ->selectRaw('null as UserId, 
                                        cc.ContactEmail as Email,
                                        cc.CompanyContactId as CompanyContactId,
                                        cc.CountryIso as CountryIso,
                                        cc.ContactPhone as ContactPhone,
                                        cc.ContactName as UserName, 
                                        c.CompanyId,
                                        c.CompanyName, 
                                        null as ClientId,
                                        (CASE WHEN co.ClientIdFrom = ? THEN ClientIdTo WHEN co.ClientIdTo = ? THEN ClientIdFrom END) as PartnerClientId,
                                        Partner.RoleId as PartnerRoleId'
                                    , [$clientId, $clientId])->get();
            $registeredContacts = [];
            $nonRegisteredContacts = [];
            foreach($companyContacts as $contact) {
                $contactIsRegistered = false;
                foreach($partners as $partner) {
                    if($partner['Email'] == $contact['Email']) {
                        $contactIsRegistered = true;
                        array_push($registeredContacts, $partner);
                        break;
                    }
                }
                if(!$contactIsRegistered) {
                    switch($contact->PartnerRoleId) {
                        case ClientRole::ENDUSER: 
                            $contact->UserRoleId = config('app.end_account_manager');
                        break;
                        case ClientRole::MANUFACTURER: 
                            $contact->UserRoleId = UserRole::MANU_ACCOUNT_MANAGER;
                        break;
                        case ClientRole::SUPPORTPARTNER: 
                            $contact->UserRoleId = UserRole::SUPPORT_ACCOUNT_MANAGER;
                        break;
                        case ClientRole::SUPPLIER: 
                            $contact->UserRoleId = config('app.supplier_account_manager');
                        break;
                    }
                    array_push($nonRegisteredContacts, $contact);
                }
            }
            array_push($users, ...$registeredContacts, ...$nonRegisteredContacts);
            return $users;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * register user in user table under partner and send email 
     */
    private function sendInvitationEmail($req)
    {
        try {
            $req->merge([
                'ClientId' => $req->PartnerClientId,
                'PartnerContactInvite' => true
            ]);
            CompanyContact::where('CompanyContactId', $req->CompanyContactId)
                            ->update([
                                'ContactName' => $req->FirstName.' '.$req->LastName, 
                                'ContactPhone' => str_replace([' ', '-'], '', substr($req->MobileNo, strpos($req->MobileNo, ' ') + 1, strlen($req->MobileNo) - 1)),
                                'CountryIso' => $req->CountryIso
                            ]);
            return $this->teamMember->store($req);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    } 

    /**
     * compose and reply message
     */
    private function composeReplyMessage($req)
    {
        try {
            DB::beginTransaction();
            $params = array();
            $req->merge(['ClientId' => $this->clientId, 'UserId' => $this->userId]);
            $message = Message::create($req->all());
            $this->insertContractsOrItemTechs($req->ContractId, $req->ItemTechId, $message);
            if ($message) {
                foreach ($req->To as $userId) {
                    $clientId = User::find($userId)->userClientLink->ClientId;
                    $arr = [
                        'ClientId' => $clientId,
                        'UserId' => $userId,
                        'ClientMessageId' => $message->ClientMessageId,
                        'IsPublic' => $message->IsPublic
                    ];
                    array_push($params, $arr);
                }
                //get all team membetrs and partners of sender
                $partnerAndTeamMembers = $this->getRecipients($req, $message->ClientId, $message->UserId);
                $partnerAndTeamMembers = array_column($partnerAndTeamMembers, 'UserId');

                //emit socket event for all team members
                GetMessageRecipients::dispatch($req->ParentClientMessageId, $req->IsPublic, auth('api')->user(), $this->clientId, $req->all(), $message,
                $partnerAndTeamMembers);

                MessageAlert::dispatch($req->ParentClientMessageId, $req->IsPublic, auth('api')->user(), $params, $req->all());
                $messageRes = MessageLink::insert($params);
                if ($messageRes) {
                    Redis::set('updateSharedTechChart: ' . $this->clientId, null);
                    DB::commit();
                    return true;
                }
            }
            DB::rollBack();
            return false;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new Exception($e->getMessage());
        }
    }

    /**
     * insert message's contract or assetid in MessageItemTech, MessageContract table
     */
    private function insertContractsOrItemTechs($contractId, $itemTechId, $message)
    {
        try {
            $contracts = array();
            $itemTechs = array();
            foreach ($contractId as $contractId) {
                array_push($contracts, [
                    'ClientMessageId' => $message->ClientMessageId,
                    'ContractId' => $contractId,
                    'Status' => 'Active',
                    'CreatedAt' => Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
            }
            foreach ($itemTechId as $itemId) {
                array_push($itemTechs, [
                    'ClientMessageId' => $message->ClientMessageId,
                    'ItemTechId' => $itemId,
                    'Status' => 'Active',
                    'CreatedAt' => Carbon::now('UTC'),
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
            }
            if (count($contracts))
                MessageContract::insert($contracts);
            if (count($itemTechs))
                MessageItemTech::insert($itemTechs);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * show received messages
     * from clientmessage, clientmessagelink table
     */
    private function inboxMessagesList($req)
    {
        try {
            $sort = getSorting($req->Sort, 'Flag','DESC');
            $paginator = Message::groupMessages($req->ItemTechId)
                ->flagDeleteRead('Inbox', $this->userId)
                ->searchInbox($req->SearchInput)
                ->when(!$req->PartnerType, function ($q){
                        $q->join('Client', 'Client.ClientId', '=', 'ClientMessage.ClientId')
                        ->join('ClientRole as cr', 'cr.ClientRoleId', '=', 'Client.RoleId');
                    })
                ->filterPartner($req->PartnerType)
                ->selectRaw(
                    'ClientMessage.ClientMessageId,
                                ClientMessage.ClientId,
                                ClientMessage.UserId,
                                ClientMessageSubject,
                                ClientMessageDetail,
                                ClientMessage.IsPublic,
                                if(cm.IsFlaged is null or cm.IsFlaged = 0, 0, 1) Flag,
                                if(cm.IsRead is null or cm.IsRead = 0, 0, 1) IsRead,
                                concat(u.FirstName, " ", u.LastName) as username,
                                ClientMessage.CreatedAt,
                                c.companyname,
                                cr.ClientRoleName as partnertype'
                )
                ->where(fn ($q) => $q->where('cm.IsDeleted', 0)->orWhere('cm.IsDeleted', null));

        $data = clone $paginator;
        $latestMessage  = $data->orderBy('ClientMessage.CreatedAt','desc')->first();
        $paginator = $paginator->orderBy($sort['Column'], $sort['Value'])
                            ->orderBy('ClientMessage.CreatedAt','desc')
                            ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12')
                            ->paginate($req->PerPage ?? Message::PAGE_COUNT_10);
        return ['paginator' => $paginator, 'latestMessage' => $latestMessage];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * show sent messages
     * from clientmessage, clientmessagelink table
     */
    private function sentMessagesList($req)
    {
        try {
            $sort = getSorting($req->Sort, 'Flag','DESC');
            $paginator = Message::join('ClientMessageLink as cml', 'cml.ClientMessageId', '=', 'ClientMessage.ClientMessageId')
                            ->join('User as u', 'u.UserId', '=', 'cml.UserId')
            ->when($req->filled('ItemTechId'), fn ($q) => $q->join('ClientMessageItemTech as cit', function ($q) use ($req) {
                $q->on('cit.ClientMessageId', '=', 'ClientMessage.ClientMessageId')
                    ->where('cit.ItemTechId', $req->ItemTechId);
            }))
             ->where('ClientMessage.UserId', $this->userId)
             ->flagDeleteRead('Sent', $this->userId)
             ->searchSent($req->SearchInput)
                ->selectRaw(
                     'ClientMessage.ClientMessageId,
                                    cml.ClientId,
                                    ClientMessage.UserId,
                                    ClientMessageSubject,
                                    ClientMessageDetail,
                                    ClientMessage.IsPublic,
                                    if(cm.IsFlaged is null or cm.IsFlaged = 0, 0, 1) Flag,
                                    if(cm.IsRead is null or cm.IsRead = 0, 0, 1) IsRead,
                                    ClientMessage.CreatedAt,
                                    concat(u.FirstName, " ", u.LastName) as username'
                )
                // ->when($req->filled('Flag'), fn ($q) => $q->orderBy('Flag', $req->Flag), fn ($q) => $q->orderBy('CreatedAt', 'desc'))
                ->where(fn ($q) => $q->where('cm.IsDeleted', 0)->orWhere('cm.IsDeleted', null));

        $data = clone $paginator;
        $latestMessage  = $data->orderBy('ClientMessage.CreatedAt','desc')->first();
        $paginator = $paginator->orderBy($sort['Column'], $sort['Value'])
                            ->orderBy('ClientMessage.CreatedAt','desc')
                            ->groupByRaw('1,2,3,4,5,6,7,8,9,10')
                            ->paginate($req->PerPage ?? Message::PAGE_COUNT_10);
        return ['paginator' => $paginator, 'latestMessage' => $latestMessage];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    /**
     * message details
     */
    public function messageDetails($req)
    {
        try {
            $message = Message::find($req->ClientMessageId);
            $message->details = $message->getDetails($req->ItemTechId);
            $messageFlag = MessagePublic::where([
                'ClientMessageId' => $message->ClientMessageId,
                'InboxOrSent' => $req->InboxOrSent,
                'UserId' => auth('api')->user()->UserId
            ])->first();
            $message->Flag = $messageFlag ? $messageFlag->IsFlaged : 0;
            $message->IsRead = $messageFlag ? $messageFlag->IsRead : 0;
            $message->companyname =  $message->companyname;
            $message->username =  $message->username;
            return $message;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * remove message
     */
    public function removeMessage($req)
    {
        try {
            return MessagePublic::updateOrInsert([
                'UserId' => $this->userId,
                'ClientMessageId' => $req->ClientMessageId,
                'InboxOrSent' => $req->InboxOrSent
            ], [
                'IsDeleted' => $req->IsDeleted
            ]);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * flag message
     */
    public function flagMessage($req)
    {
        try {
            return MessagePublic::updateOrCreate([
                'UserId' => $this->userId,
                'InboxOrSent' => $req->InboxOrSent,
                'ClientMessageId' => $req->ClientMessageId,
            ], [
                'IsFlaged' => $req->IsFlag
            ]);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * update status of message
     */
    public function updateMessageStatus($req)
    {
        try {
            $message = ClientMessage::find($req->ClientMessageId);
            //get all team membetrs and partners of sender
            $partnerAndTeamMembers = $this->getRecipients($req, $message->ClientId, $message->UserId);
            $partnerAndTeamMembers = array_column($partnerAndTeamMembers, 'UserId');
            if ($message){
                GetMessageRecipients::dispatch($req->ParentClientMessageId, $req->IsPublic, auth('api')->user(), $this->clientId, $req->all(), $message, $partnerAndTeamMembers, true);
                MessageAlert::dispatch($req->ParentClientMessageId, $req->IsPublic, auth('api')->user(), array(array('ClientMessageId' => $req->ClientMessageId, 'IsPublic' => $req->IsPublic)), $req->all(), true);
                return $message->update(['IsPublic' => $req->IsPublic]);
            }
            return false;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * update if message has been read
     */
    public function readMessage($req)
    {
        try {
            return MessagePublic::updateOrCreate([
                'UserId' => $this->userId,
                'ClientMessageId' => $req->ClientMessageId,
                'InboxOrSent' => $req->InboxOrSent
            ], [
                'IsRead' => $req->Read
            ]);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Message API Version V2 New Changes
    |--------------------------------------------------------------------------
    | Below all the api's belongs to new Message API's
    |
    */

    public function requestAction($req, $action = 'inbox')
    {
        $this->action = $action;
        $this->filters = array($req->SearchInput, $req->PartnerType);
        return ($this->action == 'inbox') ? $this->getInboxMessage($req) : $this->getSentMessage($req);
    }

    /**
     *  This method used to manipulate response object of inbox message
     *
     * @param $req
     * @return void
     */
    private function getInboxMessage($req)
    {
        $userId = auth('api')->user()->UserId;
        $this->client = auth('api')->user()->userClientLink->ClientId;
        //users who chose me as partner
        $clients = Contract::where('ClientIdTo', $this->client)
            ->orWhere('ClientIdFrom', $this->client)
            ->whereIn('ContractStatusId', [Contract::ACCEPTED, Contract::REACTIVATED, Contract::ACTIVE])
            ->pluck('ClientIdFrom', 'ClientIdTo')->toArray();
        // partners team members
        #dd($clients);
        $users = UserClientLink::whereIn('ClientId', $clients)
            ->pluck('UserId')
            ->toArray();

        /* CurrentUser Team members second section */
        $resultantUserList = array_push($users, ...UserClientLink::where('ClientId', $this->client)
            ->pluck('UserId')
            ->toArray());
        $regexp = "REGEXP CONCAT('(^|,)(', REPLACE($userId, ',', '|'), ')(,|$)')";
        \DB::enableQueryLog();
        $this->query = ($userId) ? MessageInboxView::whereRaw("UserIdTo " . $regexp . "") : $this->query;
        $this->searchFilter();
        $this->query = $this->query->OrderBy('MsgDate', $this->orderBy)
            ->paginate($req->PerPage ? $req->PerPage : Message::PAGE_COUNT_10);
        // getCollection
        $this->query->getCollection()->transform(function ($rec) use ($userId) {
            if (in_array(auth('api')->user()->UserId, explode(',', $rec->UserIdTo))) {
                $rec->Permission = 'Read';
            } else {
                $rec->Permission = 'Write';
            }
            return $rec;
        });
        return $this->query;
    }

    /**
     *  This method used to manipulate response object of sent message
     *
     * @param $req
     * @return void
     */
    private function getSentMessage($req)
    {
    }

    private function searchFilter()
    {
        dd($this->filters);
    }
}
