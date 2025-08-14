<?php

namespace App\Services\v8;

use App\Events\v8\ExportFiles;
use App\Jobs\v8\AssetTriggerJob;
use App\Jobs\v8\Contract as createContractOnBlockchain;
use App\Jobs\v8\ContractAlert;
use App\Jobs\v8\CreatePartner;
use App\Jobs\v8\ContractCancelJob;
use App\Models\Clients\ClientMessageContract;
use App\Models\Company\Company;
use App\Models\Company\CompanyContact;
use App\Models\Contract\Contract as Contracts;
use App\Models\Message\Message;
use App\Models\Message\MessageLink;
use App\Models\Transaction\Subscription;
use App\Models\User\User;
use App\Models\User\UserInviteEmail;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use App\Models\Brand;
use App\Models\LocationType;
use App\Models\Setting as SettingModel;
use App\Models\LocationType as LocationModel;
use App\Models\Clients\ClientRole;
use App\Models\Technology\ItemTech;
use Illuminate\Support\Str;
use App\Mail\AcceptContract as MailAcceptContract;
use App\Mail\RegisterMail;
use App\Mail\RegisterPartner;
use App\Mail\ContarctPdf as ContarctPdfMail;
use App\Models\Address\AddressBook;
use App\Models\Alerts\Alert;
use App\Models\Clients\Client;
use App\Models\Company\CompanyAddress;
use App\Models\Company\CompanyClientLink;
use App\Models\Contract\ContractDraft;
use App\Models\Contract\ContractLog;
use App\Models\Contract\ContractReport;
use App\Models\Partner\Partner as PartnerDetails;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use DateTime;
use Illuminate\Support\Facades\Redis;
use OpenApi\Annotations\Contact;
use Symfony\Component\HttpFoundation\Response;

class Contract
{
    protected $client;

    protected $contractId = null;

    protected $companyId = null;

    protected $currentContract;

    /**
     * @var object
     */
    protected $user;

    /**
     * @var object
     */
    protected $clientLink;

    /**
     * @var int
     */
    protected $roleId;
    protected $company;
    /**
     * @param $request
     * @param $action
     * @return void
     */
    public function getAction($request, $action)
    {
        $this->clientLink = auth('api')->user() ? auth('api')->user()->userClientLink : UserClientLink::where('UserId', $request->user->UserId)->first();
        $this->client = $this->clientLink->ClientId;
        $this->company = $this->clientLink->CompanyId;
        $this->roleId = $this->clientLink->userClient->RoleId;
        $this->user = auth('api')->user() ?? $request->user;
        switch ($action) {
            case "CancelContract":
                return $this->cancelContract($request);
            case "getContractCompanyUserList":
                return $this->getContractCompanyUserList($request);
            case "cancelPendingContract":
                return $this->cancelPendingContract($request);
            case "contractStatusUpdates":
                return $this->contractStatusUpdates($this->user->UserId, $this->company);
        }
    }

    /**
     * @param $request
     * @return void
     */
    private function cancelContract($request)
    {
        //user permission
        if ($this->currentUserPermission() != true) {
            return $this->currentUserPermission();
        }
        //request check
        $this->contractId = !empty($request->ContractId) ? $request->ContractId : $this->contractId;
        $this->companyId = !empty($request->CompanyId) ? $request->CompanyId : $this->companyId;

        // contract check
        if ($this->roleId == ClientRole::ENDUSER) {
            $contract = \App\Models\Contract\Contract::where('ContractId', $this->contractId)->where('ClientIdFrom', $this->client)->get();
        }  else {
            $contract = \App\Models\Contract\Contract::where('ContractId', $this->contractId)->where('ClientIdTo', $this->client)->get();
        }
        // contract permission
        if ($contract->count() < 1) {
            return $this->unAuthorizedStatement();
        }
        // get current contract record.
        $this->currentContract = $contract->first();

        if ($this->roleId == ClientRole::ENDUSER) {
            $this->cancelActiveContracts($request, $this->currentContract, $this->currentContract->CompanyIdFrom);
        } else {
            $this->cancelActiveContracts($request, $this->currentContract, $this->currentContract->CompanyIdTo);
        }
        // request cancel status change for active and accepted contract
        return $this->inactivateContract($request, Contracts::CANCEL_REQUEST);
    }

    private function inactivateContract($request, $contractStatusId)
    {
        $contract = \App\Models\Contract\Contract::find($request->ContractId);
        $contract->ContractStatusId = $contractStatusId;
        $contract->UpdatedBy = $this->user->UserId;
        $contract->ContractDescription = $request->Description;
        $contract->save();
        //insert into ContractLog
        Contract::createContractLog($contract);
        $partnerClientId = fetchContractPartnerClient($request->ContractId, $this->client);
        $partnerUsers = fetchUsersByClient($partnerClientId);

        $myUsers = fetchUsersByClient($this->client);

        //send contract data after update in socket
        $contractUpdate = self::getContractsReportView($request->ContractId)->first();
        //Inform partner members
        if (count($partnerUsers)) {
            $contractUpdate->BusinessName = Company::find($this->company)->CompanyName;
            foreach ($partnerUsers as $user) {
                $contractUpdate->IsRead = Contracts::NOTREAD || (DB::table('ContractRead')->where(['UserId' => $user, 'ContractId' => $contract->ContractId])->first() ? Contracts::READ : Contracts::NOTREAD);
                ExportFiles::dispatch('Contract', (object)$request->all(), User::find($partnerUsers[0]), 'Updates', $user, $contractUpdate);
            }
        }

        //Inform my members
        foreach ($myUsers as $user) {
            if ($user != $this->user->UserId) {
                $contractUpdate->IsRead = Contracts::NOTREAD || (DB::table('ContractRead')->where(['UserId' => $user, 'ContractId' => $contract->ContractId])->first() ? Contracts::READ : Contracts::NOTREAD);
            }
            ExportFiles::dispatch('Contract', (object)$request->all(), auth('api')->user(), 'Updates', $user, $contractUpdate);
        }
        return (object) ['success' => true, 'message' => 'Contract cancelled successfully.', 'contract' => $contract];
    }

    /**
     * withdraw cancellation request who created contract
     * or when user decline the cancellation request
     *
     * @return bool
     */
    public static function withdrawCancellationRequest($request)
    {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            $contract = Contracts::find($request->ContractId);
            if (auth('api')->user()->UserId == $contract->CreatedBy) {
                ContractCancelJob::dispatch(auth('api')->user()->UserId, $userClientLink->ClientId, $contract->AcceptingUserIdTo, $contract, $userClientLink->CompanyId, 'WithdrawRequest');
                getHelperFunctions()->logEmailSent('WithdrawRequest', $contract->AcceptingUserIdTo, null);
            } else {
                ContractCancelJob::dispatch(auth('api')->user()->UserId, $userClientLink->ClientId, $contract->CreatedBy, $contract, $userClientLink->CompanyId, 'DeclineRequest');
                getHelperFunctions()->logEmailSent('DeclineRequest', $contract->AcceptingUserIdTo, null);
            }
            //email logs
            
            $contractLog = ContractLog::where(['ContractId' => $request->ContractId])->orderBy('CreatedAt', 'desc')->skip(1)->first();
            $status = $contractLog ? ContractLog::find($contractLog->Id)->ContractStatusId : Contracts::ACTIVE;
            $status = Contracts::where('ContractId', $request->ContractId)->update(['ContractStatusId' => $status, 'UpdatedBy' => auth('api')->user()->UserId, 'ContractDescription' => $request->ContractDescription]);
            self::createContractLog(Contracts::find($request->ContractId));
            $partnerClientId = fetchContractPartnerClient($request->ContractId, $userClientLink->ClientId);
            $partnerUsers = fetchUsersByClient($partnerClientId);
            $myUsers = fetchUsersByClient($userClientLink->ClientId);

            //send contract data after update in socket
            $contractUpdate = self::getContractsReportView($request->ContractId)->first();

            //Inform partner members
            if (count($partnerUsers)) {
                $contractUpdate->BusinessName = Company::find($userClientLink->CompanyId)->CompanyName;
                foreach ($partnerUsers as $partner) {
                    $contractUpdate->IsRead = Contracts::NOTREAD || (DB::table('ContractRead')->where(['UserId' => $partner, 'ContractId' => $contract->ContractId])->first() ? Contracts::READ : Contracts::NOTREAD);
                    ExportFiles::dispatch('Contract', (object)$request->all(), User::find($partnerUsers[0]), 'Updates', $partner, $contractUpdate);
                }
            }

            //Inform my members
            foreach ($myUsers as $user) {
                if ($user != auth('api')->user()->UserId) {
                    $contractUpdate->IsRead = Contracts::NOTREAD || (DB::table('ContractRead')->where(['UserId' => $user, 'ContractId' => $contract->ContractId])->first() ? Contracts::READ : Contracts::NOTREAD);
                }
                ExportFiles::dispatch('Contract', (object)$request->all(), auth('api')->user(), 'Updates', $user, $contractUpdate);
            }
            return $status;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * accept cancellation request
     */
    public static function acceptCancellationRequest($request)
    {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            $contract = Contracts::find($request->ContractId);
            ContractCancelJob::dispatch(auth('api')->user()->UserId, $userClientLink->ClientId, $contract->UpdatedBy, $contract, $userClientLink->CompanyId, 'AcceptRequest');
            getHelperFunctions()->logEmailSent('acceptCancellationRequest', $userClientLink->CompanyId, null);
            $status = Contracts::where('ContractId', $request->ContractId)->update(['ContractStatusId' => Contracts::INACTIVE, 'UpdatedBy' => auth('api')->user()->UserId, 'ContractDescription' => $request->ContractDescription]);
            self::createContractLog(Contracts::find($request->ContractId));
            $partnerClientId = fetchContractPartnerClient($request->ContractId, $userClientLink->ClientId);
            $partnerUsers = fetchUsersByClient($partnerClientId);
            $myUsers = fetchUsersByClient($userClientLink->ClientId);

            //send contract data after update in socket
            $contractUpdate = self::getContractsReportView($request->ContractId)->first();
            //Inform partner members
            if (count($partnerUsers)) {
                $contractUpdate->BusinessName = Company::find($userClientLink->CompanyId)->CompanyName;
                foreach ($partnerUsers as $partner) {
                    $contractUpdate->IsRead = Contracts::NOTREAD || (DB::table('ContractRead')->where(['UserId' => $partner, 'ContractId' => $contract->ContractId])->first() ? Contracts::READ : Contracts::NOTREAD);
                    ExportFiles::dispatch('Contract', (object)$request->all(), User::find($partnerUsers[0]), 'Updates', $partner, $contractUpdate);
                }
            }

            //Inform my members
            foreach ($myUsers as $user) {
                if ($user != auth('api')->user()->UserId) {
                    $contractUpdate->IsRead = Contracts::NOTREAD || (DB::table('ContractRead')->where(['UserId' => $user, 'ContractId' => $contract->ContractId])->first() ? Contracts::READ : Contracts::NOTREAD);
                }
                ExportFiles::dispatch('Contract', (object)$request->all(), auth('api')->user(), 'Updates', $user, $contractUpdate);
            }

            return $status;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * cancel contract when status is pending
     */
    public function cancelPendingContract($request)
    {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            $contract = Contracts::find($request->ContractId);
            ContractCancelJob::dispatch(auth('api')->user()->UserId, $userClientLink->ClientId, $contract->ReceivingUserIdTo, $contract, $userClientLink->CompanyId, 'WithdrawContract');
            getHelperFunctions()->logEmailSent('cancelPendingContract', $contract->ReceivingUserIdTo, null);
            return $this->inactivateContract($request, Contracts::INACTIVE);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function cancelActiveContracts($request, $contract, $companyId)
    {
        $this->emailMessageSystemAlertToPartner($request, $contract, $companyId);
        return (object) ['success' => true, 'message' => 'email alerts sent sucessfully.'];
        //$inactivated = $this->inactivateContract($request,10);
        //if($inactivated->success == true)

    }

    private function emailMessageSystemAlertToPartner($request, $contract, $companyId)
    {
        $clientIdTo = User::find($request->To)->userClientLink->ClientId;
        // send message to recipient
        $message = $this->sendMessageToRecipient($request, $contract, $clientIdTo);

        if ($message) {
            // alert to recipient
            getHelperFunctions()->logEmailSent('emailMessageSystemAlertToPartner', $request->To, null);
            ContractCancelJob::dispatch(auth('api')->user()->UserId, $this->client, $request->To, $contract, $companyId, 'CancelRequest');
        }
        return true;
    }

    /**
     * Send Message to Recipient Partner
     * @param $request
     * @param $contract
     * @return void
     */
    private function sendMessageToRecipient($request, $contract, $clientIdTo)
    {
        // sending private message to recepiant
        $message = Message::create([
            'ClientId' => $this->client,
            'UserId' => auth('api')->user()->UserId,
            'ContractId' => $contract->ContractId,
            'ClientMessageSubject' => 'Requested for Cancel Contract' . $contract->ContractId,
            'ClientMessageDetail' => $request->Description,
            'IsPublic' => 0
        ]);
        if ($message) {
            $params = [
                'ClientId' => $clientIdTo,
                'UserId' => $request->To,
                'ClientMessageId' => $message->ClientMessageId,
                'IsPublic' => $message->IsPublic
            ];
            $messageRes = MessageLink::insert($params);
            //ClientMessageContract insert
            ClientMessageContract::create([
                'ClientMessageId' => $message->ClientMessageId,
                'ContractId' => $contract->ContractId,
                'Status' => 'Active',
                'MessageType' => 'CancelRequest'
            ]);
            return true;
        }
        return false;
    }
    /**
     * Alert to own team members. on decline of pending or active contracts.
     *
     * @return void
     */
    private function alertToOwnTeamMembers($request, $contract)
    {
        $myUsers = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                        ->where('u.UserStatus', ACTIVE)
                        ->where('ClientId', $this->client)
                        ->pluck('u.UserId')->toArray();
        ContractAlert::dispatch(
            $request->CompanyId,
            auth('api')->user()->userClient->companyClientLink->CompanyId,
            [],
            $myUsers,
            $contract->ClientIdTo,
            $this->client,
            $request->ContractId,
            $contract->contractIdReference,
            Alert::CONTRACT_PENDING
        );
    }


    /**
     * @return bool|object
     */
    private function currentUserPermission()
    {
        if (auth('api')->user()->role->RoleId == 3) {
            return $this->unAuthorizedStatement();
        }
        return true;
    }

    /**
     * @return object
     */
    private function unAuthorizedStatement()
    {
        return    (object) ['message' => 'unauthorized to cancel contract as its not belongs to you.', 'success' => false, 'code' => 422];
    }

    private function getContractCompanyUserList($request)
    {
        $this->contractId = !empty($request->ContractId) ? $request->ContractId : $this->contractId;
        $this->companyId = !empty($request->CompanyId) ? $request->CompanyId : $this->contractId;
        $contract = \App\Models\Contract\Contract::find($this->contractId);
        // show only those contacts which I have added as an EndUser
        if ($this->roleId == ClientRole::ENDUSER) {
            return Contracts::where('ContractId', $request->ContractId)
                ->join('Partner as p', 'p.CompanyId', '=', 'Contract.CompanyIdTo')
                ->join('ContractType as ct', 'ct.ClientRoleIdTo', '=', 'p.RoleId')
                ->join('PartnerContact as pc', 'pc.PartnerId', '=', 'p.PartnerId')
                ->join('CompanyContact as cc', 'cc.CompanyContactId', '=', 'pc.CompanyContactId')
                ->join('Company as c', 'c.CompanyId', '=', 'Contract.CompanyIdTo')
                ->join(USER_TABLE_ALIAS, 'u.Email', '=', 'cc.ContactEmail')
                ->join('UserRoleLink as url', 'url.UserId', '=', 'u.UserId')
                ->where('p.ClientId', $this->client)
                ->selectRaw('u.Email, u.UserId, c.CompanyName')->distinct()->get();
        } else {
            return Contracts::where('ContractId', $request->ContractId)
                ->join('Partner as p', 'p.CompanyId', '=', 'Contract.CompanyIdFrom')
                ->join('ContractType as ct', 'ct.ClientRoleIdFrom', '=', 'p.RoleId')
                ->join('PartnerContact as pc', 'pc.PartnerId', '=', 'p.PartnerId')
                ->join('CompanyContact as cc', 'cc.CompanyContactId', '=', 'pc.CompanyContactId')
                ->join('Company as c', 'c.CompanyId', '=', 'Contract.CompanyIdFrom')
                ->join(USER_TABLE_ALIAS, 'u.Email', '=', 'cc.ContactEmail')
                ->join('UserRoleLink as url', 'url.UserId', '=', 'u.UserId')
                ->where('p.ClientId', $this->client)
                ->selectRaw('u.Email, u.UserId, c.CompanyName')->distinct()->get();
        }
    }

    /**
     * get contract location data for sidebar
     * fetch data from ContractLocation table
     */
    public static function getContractLocationSidebar($req, $clientId)
    {
        try {
            $company = auth('api')->user()->userClientLink;
            $locationIds = CompanyAddress::join('AddressBook as ab', 'CompanyAddress.AddressBookId', '=', 'ab.AddressBookId')
            ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
            ->where(['CompanyId' => $company->CompanyId, 'AddressTypeId' => AddressBook::OFFICE_ADR])
                ->pluck('lt.LocationTypeId')->toArray();
            return LocationType::whereIn('LocationTypeId', $locationIds)
                ->where('LocationTypeStatus', '<>', LocationType::DELETED)
                ->distinct()
                ->select('LocationTypeId', 'LocationTypeName')->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get contract type dropdown data
     * fetch data from v_AddContract_1_ContractType view
     */
    public static function getContractType($clientId)
    {
        try {
            return DB::table('v_AddContract_1_ContractType')
            ->select(
                'ContractTypeId',
                'ContractTypeName',
                'ClientRoleIdTo'
            )
            ->distinct()->where('ClientId', $clientId)
            ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get contract with dropdown data
     * fetch data from v_AddContract_2_ContractWith view
     */
    public static function getContractWith($clientId, $clientRoleIdTo)
    {
        try {
            return DB::table('v_AddContract_2_ContractWith')
                ->select(
                    'CompanyId',
                    'CompanyName',
                    'ClientRoleName',
                    'CompanyRoleName',
                    'ClientId'
                )->distinct()
                ->where(['ClientId' => $clientId, 'CompanyRoleId' => $clientRoleIdTo, 'Status' => 'Active'])
                ->orderBy('CompanyName')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get brand dropdown data
     * fetch data from v_CompanyBrand view
     */
    public static function getBrands($clientId, $req)
    {
        try {
            return DB::table('v_CompanyBrand')
                ->select('BrandId', 'BrandName')
                ->distinct()
                ->where('CompanyId', $req->CompanyId)
                ->orderBy('BrandName')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get brand when click from contract detail page
     * fetch data from v_Brand view
     */
    public static function getBrandById($req)
    {
        try {
            return DB::table('v_Brand')
                ->select('BrandId', 'BrandName', 'BrandStatus')
                ->distinct()
                ->whereIn('BrandId', $req->BrandId)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get location dropdown data
     * fetch data from v_Clientlocation_All view
     */
    public static function getLocations($clientId, $companyId)
    {
        try {
            return DB::table('v_Clientlocation_All')->select('LocationTypeId', 'LocationTypeName')
                ->distinct()
                ->where(['ClientId' => $clientId, 'LocationTypeStatus' => LocationType::ACTIVE])
                ->orderBy('LocationTypeName', 'ASC')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get technology data
     * fetch data from v_AddContract_Technology view
     */
    public static function getTechnologies($req, $clientId)
    {
        try {
             DB::table('v_AddContract_Technology')
                ->distinct()
                ->when($req->ClientRoleIdTo == ClientRole::MANUFACTURER || count($req->BrandId) > 0, fn ($q) => $q->whereIn('BrandId', $req->BrandId))
                ->when(
                    count($req->LocationTypeId),
                    fn ($q) => $q->whereIn('LocationTypeId', $req->LocationTypeId),
                    fn ($q) => $q->whereIn('LocationTypeId', $req->AllLocation)
                )->where(['CompanyId' => $req->CompanyId, 'CompanyRoleId' => $req->ClientRoleIdTo])
                ->pluck('ItemTechId');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * fetch data for tech list page where user can unselect technologies
     */
    public static function getTechList($req, $clientId)
    {
        try {
            $user = auth('api')->user();
            return DB::table('v_AddContract_Technology')
                ->selectRaw(
                    'ClientId,
                    ItemTechId,
                    Item,
                    BrandName as Brand,
                    Status,
                    Components,
                    LocationTypeName as LocationId,
                    AssignID as AssignId,
                    ProductId,
                    AssetId'
                )->whereIn('ItemTechId', $req->ItemTechIds)
                ->when($req->filled('SearchInput'), function ($q) use ($req) {
                    $q->where(
                        fn ($q) => $q->where('AssignID', 'like', "%{$req->SearchInput}%")
                            ->orWhere('BrandName', 'like', "%{$req->SearchInput}%")
                            ->orWhere('Item', 'like', "%{$req->SearchInput}%")
                            ->orWhere('LocationTypeName', 'like', "%{$req->SearchInput}%")
                            ->orWhere('ProductId', 'like', "%{$req->SearchInput}%")
                    );
                })->groupByRaw('1, 2, 3, 4, 5, 6, 7, 8, 9, 10')->paginate(!$req->PerPage ? ItemTech::PAGE_COUNT_10 : $req->PerPage);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get permission data
     * fetch data from v_AddContract_4_Permission view
     */
    public static function getPermissions()
    {
        try {
            return DB::table('v_AddContract_4_Permission')->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get contacts data
     * fetch data from v_ClientCompanyRoleDomainAddressContact view
     */
    public static function getContacts($req, $clientId)
    {
        try {
            return PartnerDetails::join('PartnerContact as pc', 'pc.PartnerId', '=', 'Partner.PartnerId')
                ->join('CompanyContact as cc', 'cc.CompanyContactId', '=', 'pc.CompanyContactId')
                ->where(['Partner.CompanyId' => $req->CompanyId, 'Partner.RoleId' => $req->ClientRoleId, 'Partner.ClientId' => $clientId])
                ->where('pc.Status', '<>', 'Deleted')
                ->selectRaw('cc.ContactName, cc.ContactEmail, cc.CountryIso, cc.ContactPhone, cc.CompanyContactId')->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get contract terms data
     * fetch data from v_ContractTypeTermLink view
     */
    public static function getContractTerms($contractTypeId)
    {
        try {
            return DB::table('v_ContractTypeTermLink')
                ->join('ContractTerm', 'ContractTerm.ContractTermId', '=', 'v_ContractTypeTermLink.ContractTermId')
                ->select('ContractTypeTermLinkId', 'ContractTerm.ContractTermId', 'DocumentBucketKey', 'v_ContractTypeTermLink.ContractTermName', 'v_ContractTypeTermLink.TypeName')
                ->where('v_ContractTypeTermLink.ContractTypeId', $contractTypeId)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public static function generateContract($req)
    {
        try {
            $user = auth('api')->user();
            $userId = $user->UserId;
            $clientId = $user->userClientLink->ClientId;
            $draft = ContractDraft::updateOrCreate(['ContractDraftId' => $req->Id], [
                'locationId' => count($req->LocationTypeId) ? json_encode($req->LocationTypeId) : (count($req->AllLocation) ? json_encode($req->AllLocation) : null),
                'ItemTechId' => $req->ItemTechId ? json_encode($req->ItemTechId) : null,
                'BrandId' => $req->BrandId ? json_encode($req->BrandId) : null,
                'IsDynamic' => ($req->IsStatic == true) ? 0 : 1,
                'CreatedBy' => $userId,
                'UpdatedBy' => $userId,
                'ContractDescription' => $req->ContractDescription,
                'CompanyIdFrom' => $user->userClientLink->CompanyId,
                'CompanyIdTo' => $req->CompanyIdTo,
                'ClientIdFrom' => $clientId,
                'ContractTypeId' => $req->ContractTypeId,
                'ContractPermissionId' => $req->ContractPermissionId,
                'StartDate' => $req->StartDate,
                'EndDate' => $req->EndDate,
                'CompanyContactId' => $req->ContactId,
                'ContactPerson' => $req->ContactPersons ? json_encode($req->ContactPersons) : null,
                'UpdatedAt' => now()
            ]);


            if ($draft) {
                DB::commit();
                $myUsers = fetchUsersByClient($clientId);
                //Inform my members
                foreach ($myUsers as $user) {
                    ExportFiles::dispatch('Contract', (object)$req->all(), auth('api')->user(), 'Updates', $user, []);
                }
                return true;
            } else {
                DB::rollBack();
                return false;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * remove generated contract from ContractDraft table
     * mark its status as deleted
     */
    public static function removeGeneratedContract($req)
    {
        try {
            $user = auth('api')->user();
            $clientId = $user->userClientLink->ClientId;
            $draft = ContractDraft::where(['ContractDraftId' => $req->Id, 'ClientIdFrom' => $clientId])->update(['ContractDraftStatus' => Contracts::DELETED]);

            if ($draft) {
                DB::commit();
                $myUsers = fetchUsersByClient($clientId);
                //Inform my members
                foreach ($myUsers as $user) {
                    ExportFiles::dispatch('Contract', (object)$req->all(), auth('api')->user(), 'Updates', $user, []);
                }
                return true;
            } else {
                DB::rollBack();
                return false;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * save contract in database
     * insert data in contract, contractbrand, contractlocation, contractitemtech, contractemail table
     | need to refector later
     */
    public static function createContract($req, $clientId, $userId, $user) //NOSONAR
    {
        try {
            DB::beginTransaction();
            $clientPresent = false;
            $subscriptionId = Subscription::where('ClientId', $clientId)->first()->SubscriptionId;
            $contractStatusId = DB::table('ContractStatus')
                ->where('ContractStatusName', 'Pending')->first()->ContractStatusId;
            $contactDetail = CompanyContact::find($req->EmailInviteContactId);
            $inviteEmail = $contactDetail->ContactEmail;
            $contactUser = User::where('Email', $inviteEmail)->first();
            $req->merge([
                'ContractStatusId' => $contractStatusId,
                'SubscriptionId' => $subscriptionId,
                'CreatedBy' => $userId,
                'UpdatedBy' => $userId,
                'CompanyIdFrom' => $user->userClientLink->CompanyId ?? '',
                'ClientIdFrom' => $clientId,
                'ReceivingUserIdTo' => $contactUser ? $contactUser->UserId : null,
                'ReceivingCompanyContactIdTo' => !$contactUser ? $req->EmailInviteContactId : null,
                'IsDynamic' => ($req->IsStatic == true) ? 0 : 1
            ]);
            $contract = Contracts::create($req->except('LocationTypeId', 'Brand', 'Technology', 'ContactPerson', 'ContractTermId', 'ClientRoleIdTo'));
            self::createContractLog($contract);
            if ($req->filled('GenerateContractId')) {
                DB::table('ContractDraft')
                    ->where('ContractDraftId', $req->GenerateContractId)
                    ->update(['ContractDraftStatus' => 'Deleted']);
            }
            if ($contract) {
                $contractRef = 'CT' . ($contract->ContractId % 2 == 1 ? ($contract->ContractId * 10 / 2) + 1 : $contract->ContractId * 10 / 2);
                Contracts::where('ContractId', $contract->ContractId)->update(['ContractIdReference' => $contractRef]);
                foreach ($req->Brand as $brandId) {
                    DB::table('ContractBrand')->insert(['ContractId' => $contract->ContractId, 'BrandId' => $brandId]);
                }

                foreach ($req->Technology as $techId) {
                    DB::table('ContractItemTech')->insert(['ContractId' => $contract->ContractId, 'ItemTechId' => $techId]);
                }

                if (count($req->LocationTypeId)) {
                    foreach ($req->LocationTypeId as $locationId) {
                        DB::table('ContractLocation')->insert(['ContractId' => $contract->ContractId, 'LocationTypeId' => $locationId]);
                    }
                } elseif (count($req->AllLocation)) {
                    foreach ($req->AllLocation as $locationId) {
                        DB::table('ContractLocation')->insert(['ContractId' => $contract->ContractId, 'LocationTypeId' => $locationId]);
                    }
                }

                foreach ($req->PdfContact as $contact) {
                    $contact = (object)$contact;
                    if ($contact->ContactId) {
                        $user = User::where('Email', CompanyContact::find($contact->ContactId)->ContactEmail)->first();
                        if ($user) {
                            DB::table('ContractEmailCC')->insert(['ContractId' => $contract->ContractId, 'UserId' => $userId]);
                        } else {
                            DB::table('ContractEmailCC')->insert(['ContractId' => $contract->ContractId, 'CompanyContactId' => $contact->ContactId]);
                        }
                    } else {
                        DB::table('ContractEmailCC')->insert(['ContractId' => $contract->ContractId, 'ContactEmail' => $contact->ContactEmail, 'ContactName' => $contact->ContactName]);
                    }
                }

                $tCount = $req->get('Technology') && count($req->Technology) ? count($req->Technology) : 0;
                $pdf = self::dynamicHtmlContarctContent($contract->ContractId, $req->LocationTypeId, $tCount, $req->ContractTermId);
                if ($pdf) {
                    $role = DB::table('ContractType')->where('ContractTypeId', $req->ContractTypeId)->first()->ClientRoleIdTo;
                    $companyExists = CompanyClientLink::where('CompanyId', $req->CompanyIdTo)->first();
                    if(!$companyExists) {
                        Company::where('CompanyId', $req->CompanyIdTo)->update(['CompanyStatus' => Company::INVITED]);
                    }
                    $company = CompanyClientLink::with('clientRole')
                        ->where('CompanyId', $req->CompanyIdTo)
                        ->whereHas('clientRole', fn ($q) => $q->where('RoleId', $role))->first();
                    $token = Str::random(60);

                    // check if client exists for particular role
                    if ($company && $company->ClientId) {
                        $clientPresent = true;
                        $subscription = DB::table('Subscription')->where('ClientId', $company->ClientId)->first();

                        //update contract if client already present for selected company
                        Contracts::where('ContractId', $contract->ContractId)->update(['ClientIdTo' => $company->ClientId]);
                        //if subscription exists
                        if ($subscription) {
                            $users = UserClientLink::where('ClientId', $company->ClientId)->pluck('UserId')->toArray();

                            UserInviteEmail::create(['ContractId' => $contract->ContractId, 'Email' => $inviteEmail, 'Token' => $token, 'CreatedAt' => Carbon::now('UTC'), 'CompanyRoleId' => 1]);
                            Mail::send(new MailAcceptContract($inviteEmail, $token, $contract->ContractId));
                            getHelperFunctions()->logEmailSent('MailAcceptContract-createContract', $inviteEmail, null);

                            self::sendEmailToCCUsers($req, $inviteEmail, $contract, $pdf, $token);

                            $loggedInUser = auth('api')->user()->userClientLink;
                            $myUsers = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                                            ->where('u.UserStatus', ACTIVE)
                                            ->where('ClientId', $loggedInUser->ClientId)
                                            ->pluck('u.UserId')->toArray();
                            ContractAlert::dispatch(
                                $req->CompanyIdTo,
                                $loggedInUser->userClient->companyClientLink->CompanyId,
                                $users,
                                $myUsers,
                                $company->ClientId,
                                $loggedInUser->ClientId,
                                $contract->ContractId,
                                $contractRef,
                                Alert::CONTRACT_PENDING
                            );
                        } else {
                            //check if user exists
                            $findUser = UserClientLink::where('ClientId', $company->ClientId)->first()->user;

                            if ($findUser && $findUser->UserStatus == User::Active) {
                                UserInviteEmail::create(['ContractId' => $contract->ContractId, 'Email' => $inviteEmail, 'Token' => $token, 'CreatedAt' => Carbon::now('UTC'), 'CompanyRoleId' => 1]);
                                Mail::send(new MailAcceptContract($inviteEmail, $token, $contract->ContractId));
                                getHelperFunctions()->logEmailSent('MailAcceptContract-createContract', $inviteEmail, null);
                                self::sendEmailToCCUsers($req, $inviteEmail, $contract, $pdf, $token);
                            }

                            if ($findUser && $findUser->UserStatus == User::INVITED) {
                                UserInviteEmail::create(['ContractId' => $contract->ContractId, 'Email' => $findUser->Email, 'Token' => $token, 'CreatedAt' => Carbon::now('UTC'), 'CompanyRoleId' => 1]);

                                self::sendEmailToCCUsers($req, $inviteEmail, $contract, $pdf, $token);
                            }
                        }
                    } else {
                        $company = Company::where('CompanyId', $req->CompanyIdTo)->first()->CompanyName;
                        $role = DB::table('ContractType')->where('ContractTypeId', $req->ContractTypeId)->first()->ClientRoleIdTo;

                        UserInviteEmail::create(['ContractId' => $contract->ContractId, 'Email' => $inviteEmail, 'Token' => $token, 'CreatedAt' => Carbon::now('UTC'), 'CompanyRoleId' => 1]);
                        Mail::send(new RegisterPartner($inviteEmail, $role, $contactDetail->ContactPhone == '' ? '2345555555' : $contactDetail->ContactPhone, $contactDetail->CountryIso ?? 'US', $company, $token, $contract->ContractId));
                        getHelperFunctions()->logEmailSent('RegisterPartner-createContract', $inviteEmail, null);

                        static::sendEmailToCCUsers($req, $inviteEmail, $contract, $pdf, $token);
                        $loggedInUser = auth('api')->user()->userClientLink;
                        $myUsers = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                                        ->where('u.UserStatus', ACTIVE)
                                        ->where('ClientId', $loggedInUser->ClientId)
                                        ->pluck('u.UserId')->toArray();
                        ContractAlert::dispatch(
                            $req->CompanyIdTo,
                            $loggedInUser->userClient->companyClientLink->CompanyId,
                            [],
                            $myUsers,
                            null,
                            $loggedInUser->ClientId,
                            $contract->ContractId,
                            $contractRef,
                            Alert::CONTRACT_PENDING
                        );
                    }
                    DB::commit();
                    //Find all users of company with whom we have created contract
                    if ($clientPresent) {
                        $partnerUsers = fetchUsersByClient($company->ClientId);
                        //send contract data after update in socket

                        foreach ($partnerUsers as $partner) {
                            ExportFiles::dispatch('Contract', (object)$req->all(), User::find($partnerUsers[0]), 'Updates', $partner, []);
                        }
                    }

                    $myUsers = fetchUsersByClient($clientId);
                    //Inform my members
                    foreach ($myUsers as $user) {
                        ExportFiles::dispatch('Contract', (object)$req->all(), auth('api')->user(), 'Updates', $user, []);
                    }
                    return true;
                }
            } else {
                DB::rollBack();
                return false;
            }
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * check contract status
     */
    private static function contractStatusUpdates($userId, $companyId)
    {
        try {
            return Contracts::where(fn ($q) => $q->where('CompanyIdTo', $companyId)->orWhere('CompanyIdFrom', $companyId))
                ->whereIn('ContractStatusId', [Contracts::PENDING, Contracts::CANCEL_REQUEST])
                ->count();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * send email to cc users
     */
    private static function sendEmailToCCUsers($req, $inviteEmail, $contract, $pdf, $token)
    {
        try {
            foreach ($req->PdfContact as $pdfContact) {
                $contact = CompanyContact::find($pdfContact['ContactId']);
                $emails = array($inviteEmail);
                if ($contact && $inviteEmail != $contact->ContactEmail) {
                    UserInviteEmail::create(['ContractId' => $contract->ContractId, 'Email' => $contact->ContactEmail, 'Token' => $token, 'CreatedAt' => Carbon::now('UTC'), 'CompanyRoleId' => 1]);
                    array_push($emails, $contact->ContactEmail);
                } elseif (!$contact) {
                    UserInviteEmail::create(['ContractId' => $contract['ContractId'], 'Email' => $pdfContact['ContactEmail'], 'Token' => $token, 'CreatedAt' => Carbon::now('UTC'), 'CompanyRoleId' => 1]);
                    array_push($emails, $pdfContact['ContactEmail']);
                }
                Mail::send(new ContarctPdfMail($emails, $pdf));
                getHelperFunctions()->logEmailSent('ContarctPdfMail-sendEmailToCCUsers', $emails, null);
            }
        } catch (\Exception $e) {
            \Log::info($e->getLine());
            \Log::info($e->getTraceAsString());
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * get my contract details with aithentic
     * fetch data from v_contracts_report_1
     */
    public static function getMyContract($req, $clientId, $userId)
    {
        try {
            return DB::table('v_Contracts_Report_1')
                ->selectRaw(
                    'ContractType,
                        RoleId,
                        Permissions_View_Contracts Permission,
                        PartnerType,
                        Technology,
                        ContractWith,
                        SubscriptionTerm,
                        ContractStartDate,
                        ClientId,
                        UserId'
                )->where(['ClientId' => $clientId, 'UserId' => $userId])
                ->where('Permissions_View_Contracts', '<>', 'No')
                ->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create contract data in contractlog table
     */
    private static function createContractLog($contract)
    {
        try {
            $contractLog = json_decode($contract, true);
            $contractLog['ContractTermId'] = 0;
            $contractLog['ContractDescription'] = $contract->ContractDescription ?? '';
            $contractLog['ClientIdTo'] = $contract->ClientIdTo ?? 0;
            $contractLog['ContractId'] = $contract->ContractId ?? $contract->ContractDraftId;
            $contractLog['ContractStatusId'] = $contract->ContractStatusId ?? 2;
            $contractLog['SubscriptionId'] = $contract->SubscriptionId ?? $subscriptionId;
            $contractLog['ClientFromAuthorized'] = $contract->ClientFromAuthorized ?? 0;
            $contractLog['ClientFromAcknowledged'] = $contract->ClientFromAcknowledged ?? 0;
            $contractLog['ClientToAcknowledged'] = $contract->ClientToAcknowledged ?? 0;
            $contractLog['ClientToAuthorized'] = $contract->ClientToAuthorized ?? 0;
            ContractLog::create($contractLog);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * check if contract already exists
     */
    public static function checkContractExists($req)
    {
        try {
            $contracts = Contracts::where(['CompanyIdTo' => $req->CompanyIdTo, 'CompanyIdFrom' => $req->CompanyIdFrom])->get();
            $generatedContracts = ContractDraft::where(['ClientIdFrom' => auth('api')->user()->userClientLink->ClientId, 'CompanyIdTo' => $req->CompanyIdTo])->get();
            foreach ($contracts as $contract) {
                $locations = $req->LocationTypeId;
                sort($locations);
                $allLocation = $req->AllLocation;
                sort($allLocation);
                $items = $req->ItemTechId;
                sort($items);
                $brands = $req->Brand;
                sort($brands);
                if (($locations == $contract->ContractLocation || $allLocation == $contract->ContractLocation) && $items == $contract->ContractItemTech && $brands == $contract->ContractBrand && $contract->ContractStatusId != Contracts::DECLINED && $contract->ContractStatusId != Contracts::INACTIVE) {
                    throw new \Exception(__('message.contract_exists', ['contractId' => $contract->ContractIdReference, 'status' => $contract->ContractStatus]), Response::HTTP_UNPROCESSABLE_ENTITY);
                }
            }

            foreach ($generatedContracts as $contract) {
                $locations = $req->LocationTypeId;
                sort($locations);
                $allLocation = $req->AllLocation;
                sort($allLocation);
                $items = $req->ItemTechId;
                sort($items);
                $brands = $req->Brand;
                sort($brands);

                $contract->locationId ??= [];
                $contractlocationId = $contract->locationId ? json_decode($contract->locationId) : [];
                sort($contractlocationId);
                $contract->ItemTechId ??= [];
                $contractItemTechId = $contract->ItemTechId ? json_decode($contract->ItemTechId) : [];
                sort($contractlocationId);
                $contract->BrandId ??= [];
                $contractBrandId = $contract->BrandId ? json_decode($contract->BrandId) : [];
                sort($contractBrandId);
                if (($locations == $contractlocationId || ($locations !== $contractlocationId && $allLocation == $contractlocationId)) && $items == $contractItemTechId && $brands == $contractBrandId && $contract->ContractDraftStatus != Contracts::DELETED) {
                    throw new \Exception(__('message.contract_exists', ['contractId' => $contract->ContractIdReference, 'status' => ContractDraft::GENERATED]), Response::HTTP_UNPROCESSABLE_ENTITY);
                }
            }
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage(), (int)$e->getCode()); //NOSONAR
        }
    }

    /**
     * check if contact is unknown or existing
     */
    public static function checkContactExists($req)
    {
        try {
            $user = User::where('Email', $req->Email)->first();
            $contact = CompanyContact::where('ContactEmail', $req->Email)->first();
            if ($user) {
                $name = $user->FirstName . ' ' . $user->LastName;
                $company = $user->userClientLink->userCompany->CompanyName;
                $contact_user = 'User';
                $status = true;
            } elseif ($contact) {
                $name = $contact->ContactName;
                $company = Company::find($contact->CompanyId)->CompanyName;
                $contact_user = 'Contact';
                $status = true;
            } else {
                $name = null;
                $company = null;
                $contact_user = null;
                $status = false;
            }
            return array('Name' => $name, 'Company' => $company, 'Status' => $status, 'Contact_User' => $contact_user);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * fetch contract details when partner accept/decline/suspend contract
     */
    public static function fetchContractDetails($req)
    {
        try {
            $contract = Contracts::find($req->ContractId);
            // find no of tech in current contrcat which is about to be accepted
            $contractTechs = DB::table('ContractItemTech')->where('ContractId', $req->ContractId)->count();
            $currUser = auth('api')->user();
            // get current logged in client's first userid, so that we can identify whether it is end user or partner
            $subscription = $currUser->userClientLink->subscription;
            $techCount = Technology::getTechCount($req)['TechnologyCount'];
            return [
                'ContractWith' => Company::find($contract->CompanyIdFrom)->CompanyName,
                'ContractType' => DB::table('ContractType')->where('ContractTypeId', $contract->ContractTypeId)->first()->TypeName,
                'CanAccept' => ($subscription->MaxAssets - $techCount) >= $contractTechs,
                'StartDate' => $contract->StartDate,
                'EndDate' => $contract->EndDate,
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * accept/decline/suspend contract
     * update accept/decline contract in Contract table
     * create suspend table entry in ContractSuspend table
     */
    public static function updateContractStatus($req)
    {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            $req->merge(['UpdatedBy' => auth('api')->user()->UserId]);
            // update status suspend if user wants to suspend contract today otherwise use cron job for this
            // update status if status is other than suspend
            if ($req->Status) {
                $updateData = [
                    'ContractStatusId' => Contracts::ACCEPTED
                ];


                $activeAccept = null;
                /* $deleteStatus variable is used for deleting data in alert table*/
                $deleteStatus = [];

                $clientId = auth('api')->user()->userClientLink->ClientId;
                if ($req->Status == 'Accept') {
                    $date = DateTime::createFromFormat('m/d/Y', $req->contstartDate);
                    $convDate = $date->format('Y-m-d');
                }
                if ($req->Status == 'Accept' && $convDate <= Carbon::now('UTC')->toDateString()) {
                    $activeAccept = Alert::CONTRACT_ACTIVE;
                    $updateData['ClientIdTo'] = $clientId;
                    $deleteStatus[0] = Alert::CONTRACT_PENDING;
                    $updateData['ContractStatusId'] = Contracts::ACTIVE;
                    $updateData['AcceptingUserIdTo'] = auth('api')->user()->UserId;
                    CreatePartner::dispatch($clientId, $req->ContractId, auth('api')->user());
                    //update chart for current loggedin + partner client
                    Redis::set('updateTechChart: ' . $clientId, json_encode([$req->ClientIdFrom]));
                    Redis::set('updateSharedTechChart: ' . $clientId, json_encode([$req->ClientIdFrom]));
                }
                if ($req->Status == 'Accept' && $convDate > Carbon::now('UTC')->toDateString()) {
                    $activeAccept = Alert::CONTRACT_ACCEPT;
                    $updateData['ContractStatusId'] = Contracts::ACCEPTED;
                    $updateData['ClientIdTo'] = $clientId;
                    $updateData['AcceptingUserIdTo'] = auth('api')->user()->UserId;
                    $deleteStatus[0] = Alert::CONTRACT_PENDING;
                    CreatePartner::dispatch($clientId, $req->ContractId, auth('api')->user());
                }

                if ($req->Status == 'Suspend') {
                    $activeAccept = Alert::CONTRACT_SUSPENDED;
                    $updateData['ContractDescription'] = $req->ContractDescription;
                    $deleteStatus[0] = Alert::CONTRACT_ACTIVE;
                    $deleteStatus[1] = Alert::CONTRACT_REACTIVATE;
                    $updateData['ContractStatusId'] = Contracts::SUSPENDED;
                    //update chart for current loggedin + partner client
                    Redis::set('updateTechChart: ' . $clientId, json_encode([$req->ClientIdFrom]));
                    Redis::set('updateSharedTechChart: ' . $clientId, json_encode([$req->ClientIdFrom]));
                }

                if ($req->Status == 'Inactive') {
                    $activeAccept = Alert::CONTRACT_CANCELLED;
                    $updateData['ContractDescription'] = $req->ContractDescription;
                    $deleteStatus[0] = Alert::CONTRACT_ACTIVE;
                    $deleteStatus[1] = Alert::CONTRACT_REACTIVATE;
                    $updateData['ContractStatusId'] = Contracts::INACTIVE;
                }

                if ($req->Status == 'Decline') {
                    $updateData['ContractDescription'] = $req->description;
                    $updateData['ClientIdTo'] = $clientId;
                    $activeAccept = Alert::CONTRACT_DECLINED;
                    $deleteStatus[0] = Alert::CONTRACT_PENDING;
                    $updateData['ContractStatusId'] = Contracts::DECLINED;
                }
                if ($req->Status == 'Reactivate') {
                    $activeAccept = Alert::CONTRACT_REACTIVATE;
                    $deleteStatus[0] = Alert::CONTRACT_SUSPENDED;
                    $updateData['ContractStatusId'] = Contracts::REACTIVATED;
                    //update chart for current loggedin + partner client
                    Redis::set('updateTechChart: ' . $clientId, json_encode([$req->ClientIdFrom]));
                    Redis::set('updateSharedTechChart: ' . $clientId, json_encode([$req->ClientIdFrom]));
                }

                Contracts::where('ContractId', $req->ContractId)->update($updateData);
                // create entry in log table
                self::createContractLog(Contracts::find($req->ContractId));
                $contract = Contracts::where('ContractId', $req->ContractId)->first();

                if ($req->Status == 'Decline') {
                    ContractCancelJob::dispatch(auth('api')->user()->UserId, $userClientLink->ClientId, $contract->CreatedBy, $contract, $userClientLink->CompanyId, 'DeclineContract');
                    getHelperFunctions()->logEmailSent('updateContractStatus-Decline', $userClientLink->CompanyId, null);
                }
                if ($req->Status == 'Accept' && $convDate <= Carbon::now('UTC')->toDateString()) {
                    ContractCancelJob::dispatch(auth('api')->user()->UserId, $userClientLink->ClientId, $contract->CreatedBy, $contract, $userClientLink->CompanyId, 'AcceptContract');
                    getHelperFunctions()->logEmailSent('updateContractStatus-AcceptContract', $userClientLink->CompanyId, null);
                }
                if ($req->Status == 'Inactive') {
                    ContractCancelJob::dispatch(auth('api')->user()->UserId, $userClientLink->ClientId, $contract->CreatedBy, $contract, $userClientLink->CompanyId, 'InactiveContract');
                    getHelperFunctions()->logEmailSent('updateContractStatus-InactiveContract', $userClientLink->CompanyId, null);
                }
                AssetTriggerJob::dispatch();
                self::ContractStatus($contract, $activeAccept, $deleteStatus);
            }

            $partnerClientId = fetchContractPartnerClient($req->ContractId, $userClientLink->ClientId);
            $partnerUsers = fetchUsersByClient($partnerClientId);

            $myUsers = fetchUsersByClient($userClientLink->ClientId);

            //send contract data after update in socket
            $contractUpdate = self::getContractsReportView($contract->ContractId)->first();

            //Inform partner members
            $contractUpdate->BusinessName = Company::find($userClientLink->CompanyId)->CompanyName;
            foreach ($partnerUsers as $partner) {
                $contractUpdate->IsRead = Contracts::NOTREAD || (DB::table('ContractRead')->where(['UserId' => $partner, 'ContractId' => $contract->ContractId])->first() ? Contracts::READ : Contracts::NOTREAD);
                ExportFiles::dispatch('Contract', (object)$req->all(), User::find($partnerUsers[0]), 'Updates', $partner, $contractUpdate);
            }

            //Inform my members
            foreach ($myUsers as $user) {
                if ($user != auth('api')->user()->UserId) {
                    $contractUpdate->IsRead = Contracts::NOTREAD || (DB::table('ContractRead')->where(['UserId' => $user, 'ContractId' => $contract->ContractId])->first() ? Contracts::READ : Contracts::NOTREAD);
                }
                ExportFiles::dispatch('Contract', (object)$req->all(), auth('api')->user(), 'Updates', $user, $contractUpdate);
            }
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public static function ContractStatus($contract, $activeAccept, $deleteStatus)
    {
        try {
            $users = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                        ->where('u.UserStatus', ACTIVE)
                        ->where('ClientId', $contract->ClientIdFrom)
                        ->pluck('u.UserId')->toArray();
            $usersTo = UserClientLink::join(USER_TABLE_ALIAS, 'u.UserId', '=', 'UserClientLink.UserId')
                        ->where('u.UserStatus', ACTIVE)
                        ->where('ClientId', $contract->ClientIdTo)
                        ->pluck('u.UserId')->toArray();
            ContractAlert::dispatch(
                $contract->CompanyIdTo,
                $contract->CompanyIdFrom,
                $usersTo,
                $users,
                $contract->ClientIdTo,
                $contract->ClientIdFrom,
                $contract->ContractId,
                $contract->ContractIdReference,
                $activeAccept
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * get contract details for draft contract or created contract
     * fetch data from ContractDraft for draft and Contract for created contract
     */
    public static function getContractDetails($req, $companyId)
    {

        try {
            if ($req->filled('GenerateContractId')) {
                return self::getGeneratedContract($req, $companyId);
            } elseif ($req->filled('ContractId')) {
                $res = self::getCreatedContract($req->get('ContractId'));
                if ($res) {
                    return $res;
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public static function getGeneratedContract($req, $companyId)
    {
        $comments = [];
        try {
            $res = DB::table('ContractDraft as cd')->where('ContractDraftId', $req->GenerateContractId)
                ->leftJoin('ContractType as ct', 'ct.ContractTypeId', '=', 'cd.ContractTypeId')
                ->leftJoin('ClientRole as cr', 'cr.ClientRoleId', '=', 'ct.ClientRoleIdTo')
                ->leftJoin('Company as c', 'c.CompanyId', '=', 'cd.CompanyIdTo')
                ->leftJoin('ContractPermission as cp', 'cp.ContractPermissionId', '=', 'cd.ContractPermissionId')
                ->selectRaw(
                    'cd.ContractDraftId,
                        ct.TypeName,
                        ct.ContractTypeId,
                        c.CompanyName,
                        c.CompanyId,
                        cr.ClientRoleName as PartnerType,
                        cp.ContractPermissionId,
                        cp.ContractPermissionName,
                        cd.BrandId,
                        cd.StartDate,
                        cd.EndDate,
                        cd.locationId,
                        cd.ItemTechId,
                        cd.CompanyContactId,
                        cd.ContactPerson,
                        cd.ContractDescription,
                        cd.IsDynamic,
                        cd.CreatedBy,
                        cd.UpdatedAt'
                )->first();

            $brands = Brand::whereIn('BrandId', $res->BrandId ? json_decode($res->BrandId) : [])->select('BrandId', 'BrandName')->get()->makeHidden(['countries', 'companyId', 'isEditable']);
            $locations = LocationType::whereIn('LocationTypeId', $res->locationId ? json_decode($res->locationId) : [])->select('LocationTypeId', 'LocationTypeName')->get();
            $res->Brand = $brands;
            $res->ContactPerson = $res->ContactPerson ? json_decode($res->ContactPerson) : null;
            $res->Location = $locations;
            $createdByEmail = User::where('UserId', $res->CreatedBy)->first();
            if ($res->ContractDescription != '') {
                array_push($comments, array(
                    'Comment' => $res->ContractDescription,
                    'CompanyName' => $res->CompanyName,
                    'Email' => $createdByEmail->Email,
                    'Name' =>  $createdByEmail->FirstName . ' ' . $createdByEmail->LastName,
                    'UpdatedAt' => $res->UpdatedAt
                ));
            }
            $res->Comments = $comments;
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get contract listing of contracts created by this user
     * fetch data from v_contracts_report_2
     */
    public static function getContractListing($req, $companyId)
    {
        $orderByColumn = 'UpdatedAt';
        $orderByValue = 'desc';

        switch ($req->Sort) {
            case $req->Sort['BusinessName'] == "asc" || $req->Sort['BusinessName'] == "desc":
                $orderByColumn = "BusinessName";
                $orderByValue = $req->Sort['BusinessName'];
                break;
            case $req->Sort['PartnerType'] == "asc" || $req->Sort['PartnerType'] == "desc":
                $orderByColumn = "PartnerType";
                $orderByValue = $req->Sort['PartnerType'];
                break;
            case $req->Sort['Function'] == "asc" || $req->Sort['Function'] == "desc":
                $orderByColumn = "IsDynamic";
                $orderByValue = $req->Sort['Function'];
                break;
            case $req->Sort['Locations'] == "asc" || $req->Sort['Locations'] == "desc":
                $orderByColumn = "ForLocations";
                $orderByValue = $req->Sort['Locations'];
                break;
            case $req->Sort['ContractId'] == "asc" || $req->Sort['ContractId'] == "desc":
                $orderByColumn = "ContractId";
                $orderByValue = $req->Sort['ContractId'];
                break;
            case $req->Sort['EndDate'] == "asc" || $req->Sort['EndDate'] == "desc":
                $orderByColumn = "ContractEndDate";
                $orderByValue = $req->Sort['EndDate'];
                break;
            case $req->Sort['Status'] == "asc" || $req->Sort['Status'] == "desc":
                $orderByColumn = "ContractStatus";
                $orderByValue = $req->Sort['Status'];
                break;
            case $req->Sort['Permission'] == "asc" || $req->Sort['Permission'] == "desc":
                $orderByColumn = "ContractPermissions";
                $orderByValue = $req->Sort['Permission'];
                break;
            case $req->Sort['Technology'] == "asc" || $req->Sort['Technology'] == "desc":
                $orderByColumn = "ContractTechnology";
                $orderByValue = $req->Sort['Technology'];
                break;
            case $req->Sort['CreatedAt'] == "asc" || $req->Sort['CreatedAt'] == "desc":
                $orderByColumn = "CreatedAt";
                $orderByValue = $req->Sort['CreatedAt'];
                break;
        }
        try {
            $user = auth('api')->user();
            $role = $user->userClientLink->userClient->clientRole->ClientRoleName;
            $clientId = $user->userClientLink->ClientId;
            //to check if locationids from request exists in contractdraft table
            //ContractDraft table has locationId like [1,2]
            $contractDrafts = DB::table('ContractDraft')->where('ClientIdFrom', $clientId)
                ->pluck('locationId', 'ContractDraftId')->toArray();

            $contractIds = [];
            //so loop through all contracts for current logged in client
            if (count($req->LocationIds)) {
                foreach ($contractDrafts as $id => $locationIds) {
                    //check if locationid from request and locationid for current index contrcat has any common value
                    //if yes then push it to contrcatid array
                    // which will be used in location filter
                    $locationIds = json_decode($locationIds);

                    if (count(array_intersect($locationIds ?? [], $req->LocationIds))) {
                        array_push($contractIds, $id);
                    }
                }
            }
            $contracts = DB::table('Contract as c')
            ->distinct()
            ->selectRaw(
                'al.TypeName as ContractType,
                c.IsDynamic as IsDynamic,
                com.CompanyName as BusinessName,
                al.ClientRoleName as PartnerType,
                al.ContractLoc_Count as ForLocations,
                c.ContractId as ContractId,
                CAST(c.EndDate AS DATE) as ContractEndDate,
                css.ContractStatusId as ContractStatusId,
                css.ContractStatusName as ContractStatus,
                cper.ContractPermissionName as ContractPermissions,
                IF(al.IsDynamic = 1, al.AllItem_Count, al.ContractItem_Count) as ContractTechnology,
                c.ContractIdReference as ContractRefId,
                c.UpdatedAt as UpdatedAt,
                c.CreatedAt as CreatedAt,
                c.ClientIdTo as ClientIdTo,
                com1.CompanyName as CompanyNameFrom,
                c.CompanyIdFrom as CompanyIdFrom,
                c.ClientIdFrom as ClientId'
            )
            ->join('Company as com1', 'com1.CompanyId', '=', 'c.CompanyIdFrom')
            ->joinSub(DB::table('Contract as con')
            ->join('v_ContractType as ct', 'ct.ContractTypeId', '=', 'con.ContractTypeId')
            ->join('ContractLocation as cl', 'cl.ContractId', '=', 'con.ContractId')
            ->join('AddressBook as ad', 'ad.LocationTypeId', '=', 'cl.LocationTypeId')
            ->leftJoinSub(
                DB::table('v_ItemTech as it')
                    ->joinSub(
                        DB::table('ItemTech as it')
                            ->join('ItemTechHierarchy as t1', 't1.ItemTechChildId', '=', 'it.ItemTechId')
                            ->leftJoin('ItemTechHierarchy as t2', 't2.ItemTechParentId', '=', 't1.ItemTechChildId')
                            ->whereNotIn('it.LifeCycleStatusId', [7, 11, 13, 15])
                            ->where('it.ClientId', $clientId)
                            ->groupBy('it.ItemTechId', 'it.ClientId')
                            ->select([
                                'it.ClientId',
                                DB::raw('GROUP_CONCAT(DISTINCT t1.ItemTechParentId SEPARATOR ",") AS ItemTechParentId'),
                                'it.ItemTechId',
                                DB::raw('COUNT(DISTINCT t2.ItemTechChildId) AS l2')
                            ]), 'hie', function ($join) {
                                $join->on('it.ItemTechId', '=', 'hie.ItemTechId');
                            }
                    )
                    ->join('v_CompanyBrand as v_cb', 'v_cb.BrandId', '=', 'it.BrandId')
                    ->join('AddressBook as a', 'a.AddressBookId', '=', 'it.AddressBookId')
                    ->join('LocationType as loc', 'a.LocationTypeId', '=', 'loc.LocationTypeId')
                    ->join('ClientRole as cr', function ($join) {
                        $join->on('cr.ClientRoleId', '=', 'cr.ClientRoleId')
                             ->whereIn('cr.ClientRoleId', [2, 3, 4]);
                    })
                    ->where('it.ItemTechStatus', '<>', 'Deleted')
                    ->where('v_cb.CompanyId', $companyId)
                    ->select([
                        'it.ItemTechId',
                        'loc.LocationTypeId',
                        'v_cb.BrandId',
                        'it.LifeCycleStatusName as Status',
                        'it.ClientId',
                        'cr.ClientRoleName',
                        DB::raw('CASE
                            WHEN cr.ClientRoleId = 2 THEN v_cb.CompanyId
                            WHEN cr.ClientRoleId = 3 THEN it.SupplierId
                            WHEN cr.ClientRoleId = 4 THEN it.SupportPartnerId
                            ELSE NULL
                        END as CompanyId'),
                        'cr.ClientRoleId'
                    ]), 'vi', function ($join) {
                        $join->on('vi.ClientRoleName', '=', 'ct.ClientRoleNameTo')
                             ->whereRaw(
                                        '0 <> CASE WHEN con.IsDynamic THEN vi.CompanyId =
                                        con.CompanyIdTo
                                        ELSE TRUE END'
                                        )
                             ->on('vi.ClientId', '=', 'con.ClientIdFrom')
                             ->on('vi.LocationTypeId', '=', 'cl.LocationTypeId')
                             ->whereIn('vi.ItemTechId', function ($query) {
                                $query->from('ContractItemTech')
                                      ->where('ContractItemTech.ContractItemTechStatus', '<>', 'Deleted')
                                      ->whereColumn('ContractItemTech.ItemTechId', 'vi.ItemTechId')
                                      ->whereColumn('ContractItemTech.ContractId', 'con.ContractId')
                                      ->select('ContractItemTech.ItemTechId');
                            });
                    }
            )
            ->leftJoin('ContractBrand as cb', 'cb.ContractId', '=', 'con.ContractId')
            ->leftJoin('ContractItemTech as cit', function ($join) {
                $join->on('cit.ContractId', '=', 'con.ContractId')
                     ->on('cit.ItemTechId', '=', 'vi.ItemTechId')
                     ->where('cit.ContractItemTechStatus', '<>', 'Deleted');
            })
            ->groupBy(
                'con.CompanyIdTo',
                'con.ClientIdFrom',
                'ct.ClientRoleNameTo',
                'con.ContractId',
                'ct.ContractTypeId',
                'ct.TypeName',
                'con.IsDynamic'
            )
            ->orderBy('con.ContractId')
            ->select([
                'con.CompanyIdTo as CompanyId',
                'con.ClientIdFrom as ClientId',
                'ct.ClientRoleNameTo as ClientRoleName',
                'con.ContractId',
                'ct.ContractTypeId',
                'ct.TypeName',
                'con.IsDynamic',
                DB::raw('COUNT(DISTINCT cb.BrandId) as ContractBrand_Count'),
                DB::raw('GROUP_CONCAT(DISTINCT cb.BrandId SEPARATOR ",") as ContractBrand_List'),
                DB::raw('GROUP_CONCAT(DISTINCT vi.BrandId SEPARATOR ",") as ItemBrand_List'),
                DB::raw('
                            (SELECT GROUP_CONCAT(DISTINCT v0.BrandId SEPARATOR ",")
                            FROM CompanyBrand v0 WHERE v0.CompanyId = con.CompanyIdTo)
                            as AllBrand_List'
                        ),
                DB::raw('COUNT(DISTINCT cit.ItemTechId) as ContractItem_Count'),
                DB::raw('GROUP_CONCAT(DISTINCT cit.ItemTechId SEPARATOR ",") as ContractItem_List'),
                DB::raw('COUNT(DISTINCT vi.ItemTechId) as AllItem_Count'),
                DB::raw('GROUP_CONCAT(DISTINCT vi.ItemTechId SEPARATOR ",") as AllItem_List'),
                DB::raw('COUNT(DISTINCT cl.LocationTypeId) as ContractLoc_Count'),
                DB::raw('GROUP_CONCAT(DISTINCT cl.LocationTypeId SEPARATOR ",") as ContractLoc_List'),
                DB::raw('COUNT(DISTINCT vi.LocationTypeId) as ItemLoc_Count'),
                DB::raw('GROUP_CONCAT(DISTINCT vi.LocationTypeId SEPARATOR ",") as ItemLoc_List')
            ]), 'al', function ($join) {
                $join->on('al.ContractId', '=', 'c.ContractId');
            })
            ->join('Company as com', function ($join) {
                $join->on('com.CompanyId', '=', 'al.CompanyId')
                    ->whereIn('com.CompanyStatus', ['Active', 'Invited']);
            })
            ->join('ContractStatus as css', 'css.ContractStatusId', '=', 'c.ContractStatusId')
            ->join('ContractPermission as cper', 'cper.ContractPermissionId', '=', 'c.ContractPermissionId')
            ->where('al.ClientId', $clientId)
            ->where(function($query) use ($companyId) {
                $query->where('c.CompanyIdFrom', $companyId)
                      ->orWhere('c.CompanyIdTo', $companyId);
            })->when(
                        in_array(trim($role),
                        ['Manufacturer', 'Supplier', 'Support Partner']),
                        fn ($q) => $q->where('al.ClientRoleName', $role)
                    )
                ->when(
                        $req->filled('PartnerType') &&
                        count($req->PartnerType),
                        fn ($q) => $q->whereIn('al.ClientRoleName', $req->PartnerType)
                    )
                ->when(
                        $req->filled('Status') &&
                        count($req->Status),
                        fn ($q) => $q->whereIn('css.ContractStatusName', $req->Status)
                    )
                ->when(
                        $req->filled('ContractIds') &&
                        count($req->ContractIds),
                        fn ($q) => $q->whereIn('c.ContractId', $req->ContractIds)
                    )
                ->when($req->filled('LocationIds') && count($req->LocationIds), function ($q) use ($req) {
                    $q->join('ContractLocation', 'ContractLocation.ContractId', '=', 'ContractId')
                        ->join('LocationType as lt', 'ContractLocation.LocationTypeId', '=', 'lt.LocationTypeId')
                        ->whereIn('lt.LocationTypeId', $req->LocationIds);
                })->when($req->filled('SearchInput'), function ($q) use ($req) {
                    $q->where(function ($q) use ($req) {
                        $q->where('com.CompanyName', 'like', "%{$req->SearchInput}%")
                            ->orWhere('c.ContractIdReference', 'like', "%{$req->SearchInput}%");
                    });
                });
            $union = DB::table('v_Contracts_Report_2_Draft')
                ->selectRaw(
                    'ContractType,
                    IsDynamic,
                    BusinessName,
                    PartnerType,
                    ForLocations,
                    ContractDraftId as ContractId,
                    ContractEndDate,
                    0 as ContractStatusId,
                    ContractStatus,
                    ContractPermissions,
                    ContractTechnology,
                    ContractRefId,
                    UpdatedAt,
                    CreatedAt,
                    0 as ClientIdTo,
                    "" as CompanyNameFrom,
                    0 as CompanyIdFrom,
                    0 as ClientId'
                )->distinct()->where('ClientId', $clientId)
                ->where('Status', '<>', 'Deleted')
                ->when($req->filled('PartnerType') && count($req->PartnerType), fn ($q) => $q->whereIn('PartnerType', $req->PartnerType))
                ->when($req->filled('Status') && count($req->Status), fn ($q) => $q->whereIn('ContractStatus', $req->Status))
                ->when($req->filled('SearchInput'), function ($q) use ($req) {
                    $q->where(function ($q) use ($req) {
                        $q->where('BusinessName', 'like', "%{$req->SearchInput}%");
                    });
                })
                ->when(count($req->LocationIds), function ($q) use ($contractIds) {
                    $q->whereIn('ContractDraftId', $contractIds);
                })->unionAll($contracts)
                ->orderBy($orderByColumn, $orderByValue)
                ->paginate($req->PerPage ? $req->PerPage : Contracts::PAGE);
            $union->getCollection()->transform(function ($res) use ($clientId, $user) {
                if ($res->ContractStatus != 'Generated') {
                    if (auth('api')->user()->userClientLink->userClient->companyClientLink->CompanyId != $res->CompanyIdFrom) {
                        $res->BusinessName = $res->CompanyNameFrom;
                    }
                    $readUnread = DB::table('ContractRead')->where(['UserId' => $user->UserId, 'ContractId' => $res->ContractId])->first();
                    if ($readUnread || ($res->ClientId == $clientId && (!$res->ClientIdTo || $res->ClientIdTo != $clientId))) {
                        $res->IsRead = Contracts::READ;
                    } else {
                        $res->IsRead = Contracts::NOTREAD;
                    }
                } else {
                    $res->IsRead = Contracts::NOTREAD;
                }
                switch ($res->ContractStatusId) {
                    case 1:
                        $res->ContractStatus = 'Accepted';
                        break;
                    case 4:
                        $res->ContractStatus = 'Declined';
                        break;
                    case 5:
                        $res->ContractStatus = 'Suspended';
                        break;
                    case 7:
                        $res->ContractStatus = 'Reactivated';
                        break;
                }
                return $res;
            });
            return $union;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * read contract
     */
    public static function readContract($contractId)
    {
        try {
            $contractRead = DB::table('ContractRead')->where(['ContractId' => $contractId, 'UserId' => auth('api')->user()->UserId])->first();
            if (!$contractRead) {
                return DB::table('ContractRead')->insert(['ContractId' => $contractId, 'UserId' => auth('api')->user()->UserId]);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get contract details created by this user
     * fetch data from Contract
     */
    public static function getContractHtml($ContractTermId)
    {
        try {
            $contractTerm =  DB::table('ContractTerm')->where('ContractTermId', $ContractTermId)->first();
            if ($contractTerm &&  $contractTerm->DocumentOriginalName) {
                $termDoc = 'ContractDocs/' . $contractTerm->DocumentOriginalName;
                $name = substr($contractTerm->DocumentOriginalName, 0, strpos($contractTerm->DocumentOriginalName, "."));

                $storagePath = storage_path('app/public/ContractDocs/Pdf/' . $name . '.pdf');

                if (Storage::disk('s3')->exists($termDoc)) {
                    Storage::disk('local')->put('public/' . $termDoc, Storage::get($termDoc));
                    try {
                        $docStoragePath  = storage_path('app/public/ContractDocs/' . $contractTerm->DocumentOriginalName);
                        $exist = Storage::disk('local')->exists('public/' . $termDoc);
                        if ($exist) {
                            self::createPdfFromDoc($docStoragePath, $storagePath, $termDoc);
                        }
                    } catch (\Exception $e) {
                        throw new \Exception($e->getMessage()); //NOSONAR
                    }

                    $exist = Storage::disk('local')->exists('public/ContractDocs/Pdf/' . $name . '.pdf');
                    if ($exist) {
                        return $storagePath;
                    }
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Create pdf from Contarct Doc
     * in pdf form
     */
    public static function createPdfFromDoc($docStoragePath, $storagePath)
    {
        $pdf = \PhpOffice\PhpWord\IOFactory::load($docStoragePath);
        $domPdfPath = base_path('vendor/dompdf/dompdf');
        \PhpOffice\PhpWord\Settings::setPdfRendererPath($domPdfPath);
        \PhpOffice\PhpWord\Settings::setPdfRendererName('DomPDF');
        $xmlWriter = \PhpOffice\PhpWord\IOFactory::createWriter($pdf, 'PDF');
        $xmlWriter->save($storagePath, 'PDF'); //Save the PDF fil

        return $storagePath;
    }

    /**
     * get contract details created by this user
     * fetch data from Contract
     */
    public static function dynamicHtmlContarctContent($ContractId, $locationIds, $techCount, $ContractTermId)
    {
        try {
            $locations = DB::table('LocationType')->whereIn('LocationTypeId', $locationIds)->pluck('LocationTypeName')->toArray();
            $locationNames = implode(',', $locations);

            $contractTerm =  DB::table('ContractTerm')->where('ContractTermId', $ContractTermId)->first();
            if ($contractTerm) {
                $name = substr($contractTerm->DocumentOriginalName, 0, strpos($contractTerm->DocumentOriginalName, "."));

                $uniqid = time();

                $docName = storage_path('app/public/ContractDocs/Docs/' . $uniqid . '.docx');

                $mainDoc = storage_path('app/public/ContractDocs/' . $name . '.docx');
                if ($contractTerm && $contractTerm->DocumentOriginalName) {
                    $termDoc = 'ContractDocs/' . $contractTerm->DocumentOriginalName;

                    if (Storage::disk('s3')->exists($termDoc)) {
                        $templateProcessor = new \PhpOffice\PhpWord\TemplateProcessor($mainDoc);
                        $templateProcessor->setValues(array('Locations' => $locationNames, 'TechCount' => $techCount));

                        $templateProcessor->saveAs($docName);

                        $fileCreated = Storage::disk('s3')->put('ContractDocs/Docs/' . $uniqid . '.docx', file_get_contents($docName), 'private');
                        if ($fileCreated) {
                            DB::table('ContractDocument')->insert([
                                'ContractId' => $ContractId, 'ContractTermId' => $ContractTermId,
                                'DocumentLink' => Storage::url($docName),
                                'DocumentBucketKey' => $docName, 'DocumentOriginalName' => $uniqid . '.docx', 'ContractDocumentStatus' => "Inactive"
                            ]);

                            $storagePath = storage_path('app/public/ContractDocs/Pdf/' . $uniqid . '.pdf');

                            $file = self::createPdfFromDoc($docName, $storagePath);
                            if ($file) {
                                $exist = Storage::disk('local')->exists('public/ContractDocs/Pdf/' . $uniqid . '.pdf');
                                if ($exist) {
                                    return url('/storage/ContractDocs/Pdf/' . $uniqid . '.pdf');
                                }
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }



    /**
     * get contract details created by this user
     * fetch data from Contract
     */

    public static function dynamicContarctHtmlContent($ContractId)
    {
        try {
            $contractDocumentLink = DB::table('ContractDocument')->where('ContractId', $ContractId)->first();
            if ($contractDocumentLink &&  $contractDocumentLink->DocumentLink && $contractDocumentLink->DocumentOriginalName) {
                $termDoc = substr($contractDocumentLink->DocumentLink, strpos($contractDocumentLink->DocumentLink, "/ContractDocs") + 1);

                $name = substr($contractDocumentLink->DocumentOriginalName, 0, strpos($contractDocumentLink->DocumentOriginalName, "."));

                $storagePath = storage_path('app/public/ContractDocs/Pdf/' . $name . '.pdf');

                $docStoragePath = storage_path('app/public/ContractDocs/Docs/' . $name . '.docx');

                if (Storage::disk('s3')->exists($termDoc)) {
                    if (Storage::disk('local')->exists('public/ContractDocs/Pdf/' . $name . '.pdf')) {
                        return $storagePath;
                    } else {
                        $exist = Storage::disk('local')->exists('public/ContractDocs/Docs/' . $name . '.docx');
                        if ($exist) {
                            return self::createPdfFromDoc($docStoragePath, $storagePath, $termDoc);
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * download Contract
     * in pdf form
     */
    public static function downloadContractPdf($ContractId)
    {
        try {
            $contractDocumentLink = DB::table('ContractDocument')->where('ContractId', $ContractId)->first();

            if ($contractDocumentLink &&  $contractDocumentLink->DocumentLink && $contractDocumentLink->DocumentOriginalName) {
                $termDoc = substr($contractDocumentLink->DocumentLink, strpos($contractDocumentLink->DocumentLink, "/ContractDocs") + 1);
                $termDoc = substr($contractDocumentLink->DocumentLink, strpos($contractDocumentLink->DocumentLink, "/ContractDocs") + 1);

                $name = substr($contractDocumentLink->DocumentOriginalName, 0, strpos($contractDocumentLink->DocumentOriginalName, "."));
                $name = substr($contractDocumentLink->DocumentOriginalName, 0, strpos($contractDocumentLink->DocumentOriginalName, "."));

                $storagePath = storage_path('app/public/ContractDocs/Pdf/' . $name . '.pdf');
                $docStoragePath = storage_path('app/public/ContractDocs/Docs/' . $name . '.docx');

                if (Storage::disk('s3')->exists($termDoc)) {
                    if (Storage::disk('local')->exists('public/ContractDocs/Pdf/' . $name . '.pdf')) {
                        return $storagePath;
                    } else {
                        $exist = Storage::disk('local')->exists('public/ContractDocs/Docs/' . $name . '.docx');
                        if ($exist) {
                            $fileCreated = self::createPdfFromDoc($docStoragePath, $storagePath);
                            if ($fileCreated) {
                                return $storagePath;
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create pdf of privacy policy and Terms and Conditions
     * in pdf form
     */
    public static function getPrivacyPolicyAndTermsPdf()
    {
        try {
            $policy = self::getPrivacyPolicyOrTermsAndConditions('privacy');
            $terms = self::getPrivacyPolicyOrTermsAndConditions();
            $data = view('setting.termsAndPrivacyPdf', compact('policy', 'terms'));
            $storagePath = storage_path('app/public/ContractDocs/Pdf/terms.pdf');
            $phpWord = new \PhpOffice\PhpWord\PhpWord();

            $section = $phpWord->addSection();
            $section->addText($data);
            $domPdfPath = base_path('vendor/dompdf/dompdf');
            \PhpOffice\PhpWord\Settings::setPdfRendererPath($domPdfPath);
            \PhpOffice\PhpWord\Settings::setPdfRendererName('DomPDF');
            $xmlWriter = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'PDF');
            $xmlWriter->save($storagePath, 'PDF'); //Save the PDF fil
            $exist = Storage::disk('local')->exists('public/ContractDocs/Pdf/terms.pdf');
            if ($exist) {
                return $storagePath;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * get privacy policy or terms
     * @return collection
     */
    public static function getPrivacyPolicyOrTermsAndConditions($type = null)
    {
        if ($type == "privacy") {
            $terms = SettingModel::where('Type', SettingModel::PRIVACY)->first();
        } else {
            $terms = SettingModel::where('Type', SettingModel::TERMS)->first();
        }
        return $terms ? $terms->Text : '';
    }


    /**
     * download Contract
     * in pdf form
     */
    public static function downloadTermsPdf()
    {
        try {
            $storagePath = storage_path('app/public/ContractDocs/Pdf/terms.pdf');
            $path = '/storage/ContractDocs/Pdf/terms.pdf';
            if ($storagePath) {
                $exist = Storage::disk('local')->exists('public/ContractDocs/Pdf/terms.pdf');
                if ($exist) {
                    return $storagePath;
                } else {
                    $fileCreated = self::getPrivacyPolicyAndTermsPdf();
                    if ($fileCreated) {
                        return $storagePath;
                    }
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * Contract details
     * in view details
     */
    public static function getCreatedContract($ContractId)
    {
        $logs = ContractLog::where('ContractId', $ContractId)->distinct()->get();
        $comments = [];
        if ($logs->count() > 0) {
            foreach ($logs as $comment) {
                $companyName = Company::where('ClientId', $comment->ClientIdFrom)->first();
                $email = User::where('UserId', $comment->UpdatedBy)->first();
                if ($comment->ContractDescription != "") {
                    $comments[] = array(
                        'Comment' => $comment->ContractDescription,
                        'CompanyName' => $companyName->CompanyName, 'Email' => $email->Email,
                        'Name' =>  $email->FirstName . ' ' . $email->LastName,
                        'UpdatedAt' => date_format($comment->UpdatedAt, 'Y-m-d H:i:s')
                    );
                }
            }
        }

        try {
            $user = auth('api')->user();
            $clientId = $user->userClientLink->ClientId;
            $res = ContractReport::selectRaw(
                'ContractId,
                    ContractType,
                    BusinessName,
                    ContractRefId,
                    PartnerType,
                    ContractPermissions,
                    ContractBrand_List,
                    ContractLoc_List,
                    ContractTechnologyList,
                    ContractStatusId,
                    ContractStatus,
                    ContractStartDate,
                    ContractEndDate,
                    ContractDescription,
                    ReceivingUserIdTo,
                    ReceivingCompanyContactIdTo,
                    IsDynamic,
                    ContractLoc_Count,
                    ItemLoc_Count,
                    ContractTechnology,
                    CompanyIdTo,
                    ClientIdTo,
                    ClientId,
                    CompanyNameFrom,
                    CreatedBy'
            )->find($ContractId);
            $clients = CompanyClientLink::where('CompanyId', $res->CompanyIdTo)->pluck('ClientId')->toArray();

            $client = Client::with('ClientRole')->whereIn('ClientId', $clients)
                ->whereHas('ClientRole', fn ($q) => $q->where('ClientRoleName', $res->PartnerType))
                ->first();
            if ($client) {
                $client = $client->ClientId;
            }
            if ($clientId == $client) {
                if ($res->ContractStatusId == Contracts::PENDING) {
                    $res->Accept = true;
                }
                if ($res->ContractStatusId == Contracts::SUSPENDED) {
                    $res->Reactivate = true;
                }
                $res->BusinessName = $res->CompanyNameFrom;
                $client = Client::where('ClientId', $res->ClientId)->first();
                $clientRole = ClientRole::where('ClientRoleId', $client->RoleId)->first()->ClientRoleName;
                $res->PartnerType = $clientRole;
            } elseif ($clientId == $res->ClientId) {
                if ($res->ContractStatusId == Contracts::SUSPENDED) {
                    $res->Reactivate = true;
                }
            }

            switch ($res->ContractStatusId) {
                case 1:
                    $res->ContractStatus = 'Accepted';
                    break;
                case 4:
                    $res->ContractStatus = 'Declined';
                    break;
                case 5:
                    $res->ContractStatus = 'Suspended';
                    break;
                case 7:
                    $res->ContractStatus = 'Reactivated';
                    break;
            }
            $createdByEmail = User::where('UserId', $res->CreatedBy)->first();
            if (empty($comments)) {
                $comments =  array(
                    'Comment' => $res->ContractDescription,
                    'CompanyName' => $res->BusinessName,
                    'Email' => $createdByEmail->Email,
                    'Name' =>  $createdByEmail->FirstName . ' ' . $createdByEmail->LastName,
                    'UpdatedAt' => date_format($comment->UpdatedAt, 'Y-m-d H:i:s')
                );
            }

            $res->Comments = $comments;
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * find contract Location
     *
     */
    public static function findLocation($request)
    {
        $ItemTechIds = $request->ItemTechIds;
        $ids = $request->Ids;
        if (count($ids)) {
           return LocationModel::with(['address' => function ($query) use ($ItemTechIds) {
                $query
                    ->withCount(['technology' => function ($q) use ($ItemTechIds) {
                        $q->whereIn('ItemTechId', $ItemTechIds);
                    }]);
            }])
                ->whereIn('LocationTypeId', $ids)->get();
        }
    }


    //create blockchain Contarct
    public static function createContractBlockchain($contract)
    {
        createContractOnBlockchain::dispatch($contract);
    }

    public static function getContractsReportView($contractId) {
        try {
            return DB::table('Contract as c')
                ->select([
                    'al.TypeName as ContractType',
                    'com.CompanyName as BusinessName',
                    'al.ClientRoleName as PartnerType',
                    'al.ContractLoc_Count as ForLocations',
                    'c.ContractIdReference as ContractRefId',
                    DB::raw('CAST(c.EndDate AS DATE) as ContractEndDate'),
                    'css.ContractStatusId as ContractStatusId',
                    'css.ContractStatusName as ContractStatus',
                    'cper.ContractPermissionName as ContractPermissions',
                    DB::raw('IF(al.IsDynamic = 1, al.AllItem_Count, al.ContractItem_Count) as ContractTechnology'),
                    'c.ClientIdFrom as ClientId',
                    'c.CreatedBy as CreatedBy',
                    'c.ClientIdTo as ClientIdTo',
                    'com1.CompanyName as CompanyNameFrom',
                    'c.CompanyIdFrom as CompanyIdFrom',
                    'c.CompanyIdTo as CompanyIdTo',
                    'c.ContractId as ContractId',
                    'c.IsDynamic as IsDynamic',
                    'c.ReceivingUserIdTo as ReceivingUserIdTo',
                    'c.AcceptingUserIdTo as AcceptingUserIdTo',
                    'c.ReceivingCompanyContactIdTo as ReceivingCompanyContactIdTo',
                    DB::raw('CAST(c.StartDate AS DATE) as ContractStartDate'),
                    DB::raw('IF(al.IsDynamic = 1, al.AllItem_List, al.ContractItem_List) as ContractTechnologyList'),
                    'al.ContractBrand_Count as ContractBrand_Count',
                    'al.ContractBrand_List as ContractBrand_List',
                    'al.ItemBrand_List as ItemBrand_List',
                    'al.AllBrand_List as AllBrand_List',
                    'al.ContractItem_Count as ContractItem_Count',
                    'al.ContractItem_List as ContractItem_List',
                    'al.AllItem_Count as AllItem_Count',
                    'al.AllItem_List as AllItem_List',
                    'al.ContractLoc_Count as ContractLoc_Count',
                    'al.ContractLoc_List as ContractLoc_List',
                    'al.ItemLoc_Count as ItemLoc_Count',
                    'al.ItemLoc_List as ItemLoc_List',
                    'c.ContractDescription as ContractDescription',
                    'c.CreatedAt as CreatedAt',
                    'c.UpdatedAt as UpdatedAt',
                ])
                ->distinct()
                ->join('Company as com1', 'com1.CompanyId', '=', 'c.CompanyIdFrom')
                ->join('v_Contract_All as al', 'al.ContractId', '=', 'c.ContractId')
                ->join('Company as com', function ($join) {
                    $join->on('com.CompanyId', '=', 'al.CompanyId')
                        ->whereIn('com.CompanyStatus', ['Active', 'Invited']);
                })
                ->join('ContractStatus as css', 'css.ContractStatusId', '=', 'c.ContractStatusId')
                ->join('ContractPermission as cper', 'cper.ContractPermissionId', '=', 'c.ContractPermissionId')
                ->where('c.ContractId', $contractId);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
