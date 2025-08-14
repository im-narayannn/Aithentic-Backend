<?php

namespace App\Services\v7;

use App\Jobs\v7\GetMessageRecipientsV7 as GetMessageRecipients;
use App\Jobs\v7\MessageAlertV7 as MessageAlert;
use App\Models\{
    Contract\Contract,
    Message\Message,
    Message\MessageLink,
    Technology\ItemTech,
    User\User,
    User\UserClientLink,
};
use App\Models\Clients\ClientMessage;
use App\Models\Clients\ClientRole;
use App\Models\Company\CompanyContact;
use App\Models\Message\MessageContract;
use App\Models\Message\MessageItemTech;
use App\Models\Message\MessagePublic;
use App\Models\Partner\Partner;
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

    protected $roleId;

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
                    $filterAccContract = Contract::leftJoin(
                        CONTRACTITEMTECH_ALIAS,
                        'cit.ContractId',
                        '=',
                        'Contract.ContractId'
                    )
                        ->whereIn('ContractStatusId', [
                            Contract::REACTIVATED,
                            Contract::ACTIVE
                        ])
                        ->whereIn('Contract.ContractId', $request->ContractId)
                        ->pluck('ItemTechId')
                        ->toArray();

                    $assets = ItemTech::whereIn('ItemTechId', $filterAccContract)
                        ->when($request->filled('SearchInput'), function ($q) use ($request) {
                            $q->where('AssetId', 'like', "%{$request->SearchInput}%");
                        })
                        ->select('AssetId', 'ItemTechId')
                        ->paginate(Contract::PAGE);
                } else {
                    $assets = ItemTech::join(
                        'LifeCycleStatus as ls',
                        'ls.LifeCycleStatusId',
                        '=',
                        'ItemTech.LifeCycleStatusId'
                    )->whereNotIn('ls.LifeCycleStatusName', [
                        ItemTech::DISPOSEDNAME,
                        ItemTech::NOTREQUIRED
                    ])->when($request->filled('SearchInput'), function ($q) use ($request) {
                        $q->where('AssetId', 'like', "%{$request->SearchInput}%");
                    })->where('ItemTech.ClientId', $this->clientId)
                        ->select('AssetId', 'ItemTechId')
                        ->paginate(Contract::PAGE);
                }
            } else {
                $filterAccContract = Contract::leftJoin(
                    CONTRACTITEMTECH_ALIAS,
                    'cit.ContractId',
                    '=',
                    'Contract.ContractId'
                )
                    ->whereIn('ContractStatusId', [
                        Contract::REACTIVATED,
                        Contract::ACTIVE
                    ])
                    ->when(
                        count($request->ContractId),
                        function ($q) use ($request) {
                            $q->whereIn('Contract.ContractId', $request->ContractId);
                        },
                        function ($q) {
                            $q->where(function ($q) {
                                $q->where('ClientIdTo', $this->clientId)
                                    ->orWhere('ClientIdFrom', $this->clientId);
                            });
                        }
                    )
                    ->pluck('ItemTechId')
                    ->toArray();

                $assets = ItemTech::whereIn('ItemTechId', $filterAccContract)
                    ->when($request->filled('SearchInput'), function ($q) use ($request) {
                        $q->where('AssetId', 'like', "%{$request->SearchInput}%");
                    })
                    ->select('AssetId', 'ItemTechId')
                    ->orderBy('AssetId', 'asc')
                    ->paginate(Contract::PAGE);
            }

            return $assets;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }



    /**
     * contract id dropdown
     */
    private function getContracts($request)
    {
        try {
            return Contract::leftJoin(CONTRACTITEMTECH_ALIAS, 'cit.ContractId', '=', 'Contract.ContractId')
                ->leftJoin('Company as com', function ($q) {
                    $q->on('com.CompanyId', '=', DB::raw(
                        '(case when Contract.CompanyIdFrom = ' . auth('api')->user()->userClientLink->CompanyId .
                            ' then Contract.CompanyIdTo else Contract.CompanyIdFrom end)'
                    ));
                })
                ->whereIn('Contract.ContractStatusId', [
                    Contract::REACTIVATED,
                    Contract::ACTIVE
                ])
                ->where(function ($q) {
                    $q->where('ClientIdTo', $this->clientId)
                        ->orWhere('ClientIdFrom', $this->clientId);
                })
                ->when(count($request->ItemTechId), function ($q) use ($request) {
                    $q->whereIn('cit.ItemTechId', $request->ItemTechId);
                })
                ->when($request->filled('SearchInput'), function ($q) use ($request) {
                    $q->where('Contract.ContractIdReference', 'like', "%{$request->SearchInput}%");
                })
                ->select(
                    'Contract.ContractIdReference',
                    'Contract.ContractId',
                    'ContractStatusId',
                    'com.CompanyName'
                )
                ->distinct()
                ->paginate(Contract::PAGE);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * get list of recipients
     * recipients will consist of partners and members
     */
    private function getRecipients(
        $request,
        $clientId,
        $userId,
        $status = null
    ) {
        try {
            // Determine the status values to exclude
            if ($status && $status == ACTIVE) {
                $status = [User::DELETED, User::INACTIVE, User::INVITED];
            } else {
                $status = [User::DELETED];
            }

            // Retrieve user IDs for the given client
            $userIds = UserClientLink::where('ClientId', $clientId)
                ->pluck('UserId')
                ->toArray();

            // Retrieve users based on user IDs and other conditions
            $users = User::whereIn('User.UserId', $userIds)
                ->join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
                ->join('Company as c', 'c.CompanyId', '=', 'ucl.CompanyId')
                ->where('User.UserId', '<>', $userId ? $userId : auth('api')->user()->UserId)
                ->whereNotIn('UserStatus', $status)
                ->selectRaw(
                    'User.UserId,
                     User.UserStatus,
                     Email,
                     concat(FirstName, " ", Lastname) as UserName,
                     c.CompanyName,
                     ucl.ClientId'
                )
                ->when(
                    $request->SearchInput != '' && $request->SearchInput != null,
                    fn($q) => $q->where('Email', 'like', "%{$request->SearchInput}%")
                )
                ->get()
                ->makeHidden(['companytimezone', 'tzapplied', 'timezone'])
                ->toArray();

            // Retrieve clients associated with the given contract
            $clients = Contract::whereIn('ContractStatusId', [Contract::REACTIVATED, Contract::ACTIVE])
                ->whereIn('ContractId', $request->ContractId)
                ->selectRaw(
                    '(CASE
                        WHEN ClientIdFrom = ? THEN ClientIdTo
                        WHEN ClientIdTo = ? THEN ClientIdFrom
                     END) as ClientId',
                    [$clientId, $clientId]
                )
                ->get()
                ->pluck('ClientId')
                ->toArray();

            // Get partner contacts
            $res = $this->getPartnerContacts(
                $clients,
                $clientId,
                $request->SearchInput,
                $request->ContractId,
                $users
            );

            // Sort results by user name
            usort($res, fn($a, $b) => strcmp(strtolower($a['UserName']), strtolower($b['UserName'])));

            // Return paginated or non-paginated results
            if (!$request->Paginate) {
                return $res;
            } else {
                return new LengthAwarePaginator(
                    array_slice($res, Contract::PAGE * ($request->page - 1), Contract::PAGE),
                    count($res),
                    Contract::PAGE,
                    $request->page
                );
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }


    private function getPartnerContacts(
        $clients,
        $clientId,
        $searchInput,
        $contractId,
        $users
    ) {
        try {
            // Retrieve partner IDs
            $partnerIds = UserClientLink::whereIn('ClientId', $clients)
                ->pluck('UserId')
                ->toArray();

            // Get partner details
            $partners = User::whereIn('User.UserId', $partnerIds)
                ->join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
                ->join('Company as c', 'c.CompanyId', '=', 'ucl.CompanyId')
                ->selectRaw(
                    'User.UserId,
                     Email,
                     concat(FirstName, " ", Lastname) as UserName,
                     c.CompanyName,
                     ucl.ClientId,
                     User.UserStatus'
                )
                ->where('UserStatus', '<>', 'Deleted')
                ->when(
                    !is_null($searchInput),
                    fn($q) =>
                    $q->where('Email', 'like', "%{$searchInput}%")
                )
                ->get()
                ->makeHidden(['companytimezone', 'tzapplied', 'timezone'])
                ->toArray();

            // Get company contacts
            $companyContacts = Partner::where([
                'Partner.ClientId' => $clientId,
                'Partner.Status' => ACTIVE
            ])
                ->join('Contract as co', function ($q) {
                    $q->on('co.CompanyIdTo', 'Partner.CompanyId')
                        ->orOn('co.CompanyIdFrom', 'Partner.CompanyId');
                })
                ->join('ContractType as ct', function ($q) {
                    $q->on('ct.ContractTypeId', 'co.ContractTypeId')
                        ->on(function ($q) {
                            $q->on('ct.ClientRoleIdFrom', 'Partner.RoleId')
                                ->orOn('ct.ClientRoleIdTo', 'Partner.RoleId');
                        });
                })
                ->join('PartnerContact as pc', 'pc.PartnerId', 'Partner.PartnerId')
                ->join('CompanyContact as cc', 'cc.CompanyContactId', 'pc.CompanyContactId')
                ->leftJoin('Company as c', 'c.CompanyId', 'cc.CompanyId')
                ->whereIn('co.ContractStatusId', [Contract::REACTIVATED, Contract::ACTIVE])
                ->whereIn('co.ContractId', $contractId)
                ->where('pc.Status', ACTIVE)
                ->where('cc.Status', ACTIVE)
                ->whereNotNull('ContactEmail')
                ->selectRaw(
                    'null as UserId,
                     cc.ContactEmail as Email,
                     cc.CompanyContactId as CompanyContactId,
                     cc.CountryIso as CountryIso,
                     cc.ContactPhone as ContactPhone,
                     cc.ContactName as UserName,
                     c.CompanyId,
                     c.CompanyName,
                     null as ClientId,
                     (CASE
                        WHEN co.ClientIdFrom = ? THEN ClientIdTo
                        WHEN co.ClientIdTo = ? THEN ClientIdFrom
                      END) as PartnerClientId,
                     Partner.RoleId as PartnerRoleId',
                    [$clientId, $clientId]
                )
                ->get();

            $registeredContacts = [];
            $nonRegisteredContacts = [];

            // Classify contacts
            foreach ($companyContacts as $contact) {
                $contactIsRegistered = false;

                foreach ($partners as $partner) {
                    if ($partner['Email'] == $contact['Email']) {
                        $contactIsRegistered = true;
                        array_push($registeredContacts, $partner);
                        break;
                    }
                }

                if (!$contactIsRegistered) {
                    switch ($contact->PartnerRoleId) {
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
            throw new Exception($e->getMessage()); //NOSONAR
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
                    'ContactName' => $req->FirstName . ' ' . $req->LastName,
                    'ContactPhone' => str_replace(
                        [' ', '-'],
                        '',
                        substr(
                            $req->MobileNo,
                            strpos($req->MobileNo, ' ') + 1,
                            strlen($req->MobileNo) - 1
                        )
                    ),
                    'CountryIso' => $req->CountryIso
                ]);

            return $this->teamMember->store($req);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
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

            $req->merge([
                'ClientId' => $this->clientId,
                'UserId' => $this->userId
            ]);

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

                // Get all team members and partners of sender
                $partnerAndTeamMembers = $this->getRecipients(
                    $req,
                    $message->ClientId,
                    $message->UserId,
                    ACTIVE
                );
                $partnerAndTeamMembers = array_column($partnerAndTeamMembers, 'UserId');

                // Emit socket event for all team members
                GetMessageRecipients::dispatch(
                    $req->ParentClientMessageId,
                    $req->IsPublic,
                    auth('api')->user(),
                    $this->clientId,
                    $req->all(),
                    $message,
                    $partnerAndTeamMembers
                );

                MessageAlert::dispatch(
                    $req->ParentClientMessageId,
                    $req->IsPublic,
                    auth('api')->user(),
                    $params,
                    $req->all()
                );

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
            throw new Exception($e->getMessage()); //NOSONAR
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
            if (count($contracts)) {
                MessageContract::insert($contracts);
            }
            if (count($itemTechs)) {
                MessageItemTech::insert($itemTechs);
            }
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * show received messages
     * from clientmessage, clientmessagelink table
     */
    private function inboxMessagesList($req)
    {
        try {
            $sort = getSorting($req->Sort, 'Flag', 'DESC');

            $paginator = Message::groupMessages($req->ItemTechId)
                ->flagDeleteRead('Inbox', $this->userId)
                ->searchInbox($req->SearchInput)
                ->when(!$req->PartnerType, function ($q) {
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
                ->where(
                    fn($q) => $q->where('cm.IsDeleted', 0)
                        ->orWhere('cm.IsDeleted', null)
                );

            $data = clone $paginator;

            $latestMessage = $data->orderBy('ClientMessage.CreatedAt', 'desc')->first();

            $paginator = $paginator->orderBy($sort['Column'], $sort['Value'])
                ->orderBy('ClientMessage.CreatedAt', 'desc')
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12')
                ->paginate($req->PerPage ?? Message::PAGE_COUNT_10);

            return [
                'paginator' => $paginator,
                'latestMessage' => $latestMessage
            ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * show sent messages
     * from clientmessage, clientmessagelink table
     */
    private function sentMessagesList($req)
    {
        try {
            $sort = getSorting($req->Sort, 'Flag', 'DESC');

            $paginator = Message::join('ClientMessageLink as cml', 'cml.ClientMessageId', '=', 'ClientMessage.ClientMessageId')
                ->join('User as u', 'u.UserId', '=', 'cml.UserId')
                ->when(
                    $req->filled('ItemTechId'),
                    fn($q) =>
                    $q->join('ClientMessageItemTech as cit', function ($q) use ($req) {
                        $q->on('cit.ClientMessageId', '=', 'ClientMessage.ClientMessageId')
                            ->where('cit.ItemTechId', $req->ItemTechId);
                    })
                )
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
                ->where(fn($q) => $q->where('cm.IsDeleted', 0)->orWhere('cm.IsDeleted', null));

            $data = clone $paginator;

            $latestMessage = $data->orderBy('ClientMessage.CreatedAt', 'desc')->first();

            $paginator = $paginator->orderBy($sort['Column'], $sort['Value'])
                ->orderBy('ClientMessage.CreatedAt', 'desc')
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10')
                ->paginate($req->PerPage ?? Message::PAGE_COUNT_10);

            return [
                'paginator' => $paginator,
                'latestMessage' => $latestMessage
            ];
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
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
            throw new Exception($e->getMessage()); //NOSONAR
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
            throw new Exception($e->getMessage()); //NOSONAR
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
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * update status of message
     */
    public function updateMessageStatus($req)
    {
        try {
            $message = ClientMessage::find($req->ClientMessageId);

            // Get all team members and partners of sender
            $partnerAndTeamMembers = $this->getRecipients(
                $req,
                $message->ClientId,
                $message->UserId
            );
            $partnerAndTeamMembers = array_column($partnerAndTeamMembers, 'UserId');

            if ($message) {
                GetMessageRecipients::dispatch(
                    $req->ParentClientMessageId,
                    $req->IsPublic,
                    auth('api')->user(),
                    $this->clientId,
                    $req->all(),
                    $message,
                    $partnerAndTeamMembers,
                    true
                );

                MessageAlert::dispatch(
                    $req->ParentClientMessageId,
                    $req->IsPublic,
                    auth('api')->user(),
                    [
                        [
                            'ClientMessageId' => $req->ClientMessageId,
                            'IsPublic' => $req->IsPublic
                        ]
                    ],
                    $req->all(),
                    true
                );

                return $message->update(['IsPublic' => $req->IsPublic]);
            }

            return false;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * update if message has been read
     */
    public function readMessage($req)
    {
        try {
            return MessagePublic::updateOrCreate(
                [
                    'UserId' => $this->userId,
                    'ClientMessageId' => $req->ClientMessageId,
                    'InboxOrSent' => $req->InboxOrSent
                ],
                [
                    'IsRead' => $req->Read
                ]
            );
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
}
