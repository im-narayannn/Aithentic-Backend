<?php

namespace App\Services\v1;

use App\Events\v1\ExportFiles;
use App\Jobs\v1\InviteTeamMember;
use App\Models\{
    User\UserClientLink as UserClientLinkModel,
    User\User as UserModel,
    User\UserRoleLink as UserRoleLinkModel,
    User\UserInviteEmail as UserInviteEmailModel,
    RolePermission as RolePermissionModel,
    Clients\ClientDeptLink as ClientDeptLinkModel,
    Department as DepartmentModel,
    LocationType as LocationModel,
    LocationType,
};
use App\Models\Clients\Client;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Mail;
use App\Models\Company\CompanyContact;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Models\Technology\ItemTechLog;
use App\Models\User\UserRole;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use stdClass;
use Stripe\Service\Terminal\LocationService;
use Symfony\Component\HttpFoundation\JsonResponse;

class TeamMember
{

    /**
     * @var \Stripe\StripeClient
     */
    protected $stripe;

    public function __construct()
    {
        $stripeConfig = app('StripeConfig');
    $stripeSecret = $stripeConfig['STRIPE_SECRET'];
        $this->stripe = new \Stripe\StripeClient($stripeSecret);
    }

    public function store($req)
    {
        // Check if the request is for converting an assignee to a team member.
        // If the "Id" key is present in the request, it indicates a conversion request.
        if (isset($req->Id) && $req->Id) {
            $itemAssignedId = $req->Id;
            foreach ($req->all() as $key => $values) {
                if ($key == 'Id') {
                    unset($req[$key]);
                    break;
                }
            }
        }
        DB::beginTransaction();
        $user = $this->storeUserModelInfo($req);
        if ($user && $user->UserId) {
            $clientRole = $this->storeClientRole($req, $user);
            if ($clientRole && $clientRole->RoleId) {
                $department = $this->storeDepartment($req, $user->UserId);
                if ($department && $department->ClientDeptLinkId) {
                    //added this condition as now as partner is sending registering request for non loggedin user
                    if(isset($req->PartnerContactInvite) && $req->PartnerContactInvite) {
                        $client = Client::where('ClientId', $req->ClientId)->first();
                    } else {
                        $client = auth('api')->user()->userClientlink->userClient;
                    }
                    $employeeConfig = $client->EmployeeIdConfig;
                    if ($employeeConfig && !$req->EmployeeId) {
                        $employeeId = $this->updateEmployeeId($user->UserId);
                    }
                    $userDepartment = $this->updateDepartmentIdInUsers($department->ClientDeptLinkId, $user->UserId);
                    $token = Str::random(60);
                    $userInvite = UserInviteEmailModel::updateOrInsert(
                        ['Email' => $req->Email],
                        [
                            'Token' => $token,
                            'CreatedAt' => Carbon::now('UTC'),
                            'UserType' => UserInviteEmailModel::TeamMember,
                            'CompanyRoleId' => '1',
                            'MailType' => TEAM_MEMBER_INVITE,
                            'Status'=> 'Active'
                        ]
                    );

                    if ($userInvite) {
                        InviteTeamMember::dispatch($req->Email, $token);
                    }

                    // send new added team member to all other team members except loggedin user
                    if(isset($req->PartnerContactInvite) && $req->PartnerContactInvite) {
                        $teamMembers = findTeamMembers($client->ClientId, null, ACTIVE);
                    } else {
                        $teamMembers = findTeamMembers($client->ClientId, auth('api')->user()->UserId, ACTIVE);
                    }
                    if(!$req->has('isBulk') || ($req->has('isBulk') && !$req->isBulk)) {
                        foreach($teamMembers as $member) {
                            ExportFiles::dispatch(TEAM_MEMBER_DETAILS_SOCKET, (object)$req->all(), isset($req->PartnerContactInvite) && $req->PartnerContactInvite ? UserModel::find($user->UserId) : auth('api')->user(), CREATE, $member, $user);
                        }
                    }
                    /** Verify if the request involves converting an assignee to a team member.
                     * If the "Id" key is present in the request during the creation of the team member,
                     * it indicates a request to convert an assignee into a new team member.
                     */
                    if (isset($req->Type) && $req->Type == "Convert") {
                        // Update the ItemAssigned record based on the provided Id
                        ItemAssigned::where("ItemAssignedId", $itemAssignedId)
                            ->update([
                                "FirstName" => null,
                                "LastName" => null,
                                "AssignedEmail" => null,
                                "AssignedEmployeeId" => null,
                                "UserId" => $user->UserId
                            ]);
                    }
                    DB::commit();

                    // partner contact invite to be executed from message unregistered contact
                    if(isset($req->PartnerContactInvite) && $req->PartnerContactInvite) {
                        return $user->UserId;
                    } else {
                        return isset($employeeId) ? $employeeId : $req->EmployeeId;
                    }
                }
            }

        }
        DB::rollBack();
        return false;
    }

    //store team member with employee id if chosen internal
    //else store userid + departmentid if chosen system generated
    public function storeUserModelInfo($req)
    {
        $req->merge([
            "UserStatus" => UserModel::INVITED,
            "UserType" => UserModel::TEAM_MEMBER,
            "MobileNo" => str_replace([' ', '-'], '', substr($req->MobileNo, strpos($req->MobileNo, ' ') + 1, strlen($req->MobileNo) - 1))
        ]);

        //added this condition as now as partner is sending registering request for non loggedin user
        if(isset($req->PartnerContactInvite) && $req->PartnerContactInvite) {
            $employeeConfig = Client::where('ClientId', $req->ClientId)->first()->EmployeeIdConfig;
        } else {
            $employeeConfig = auth('api')->user()->userClientlink->userClient->EmployeeIdConfig;
        }

        if ($employeeConfig && !$req->EmployeeId) {
            $array = $req->only('FirstName', 'LastName', 'MobileNo', 'Email', 'Position', 'LocationTypeId', 'CountryIso', 'UserStatus', 'UserType', 'CountryCode');
            $array['EmployeeId'] = '1'; //dummy it will be updated
        } else {
            $array = $req->only('FirstName', 'LastName', 'MobileNo', 'Email', 'Position', 'LocationTypeId', 'EmployeeId', 'CountryIso', 'UserStatus', 'UserType', 'CountryCode');
        }
        //Check Email in user where status is deleted then update itself
        $emailPresent = DB::table('User')
                        ->where('Email', $req->Email)
                        ->where('UserStatus', UserModel::DELETED)
                        ->first();
        if ($emailPresent) {
            //update the user and user status on same email id
            $req->UserStatus=UserModel::DELETED;
            $Update = $this->update($req, $emailPresent->UserId, $emailPresent->Email);
            return $response = DB::table('User')->where('Email', $req->Email)->first();
        }
        $response = UserModel::create($array);
        return $response;
    }

    //update employeeid as combination of userid + clientdepartmentlinkid if chosen external
    //update in user table
    public function updateEmployeeId($userId)
    {
        $clientId = auth('api')->user()->userClientLink->ClientId;
        UserModel::where('UserId', $userId)->update(['EmployeeId' => $clientId . "" . $userId]);
        return $clientId . "" . $userId;
    }

    //store client role
    public function storeClientRole($request, $user)
    {
        $url = UserRoleLinkModel::where('UserId', $user->UserId);
        if(in_array($request->get('UserRoleId'),[
                UserRole::ENDUSERSUBSCRIBER,
                UserRole::MANUSUBSCRIBER,
                UserRole::SUPPLIERSUBSCRIBER,
                UserRole::SUPPORTSUBSCRIBER
            ])) {
            $client = auth('api')->user()->userClientLink->userClient;
            $subscriberUser = UserClientLinkModel::leftJoin(
                    'UserRoleLink as url',
                    'url.UserId', '=',
                    'UserClientLink.UserId'
                    )->whereIn('url.RoleId',[
                        UserRole::ENDUSERSUBSCRIBER,
                        UserRole::MANUSUBSCRIBER,
                        UserRole::SUPPLIERSUBSCRIBER,
                        UserRole::SUPPORTSUBSCRIBER
                    ])->where('UserClientLink.ClientId', $client->ClientId)
                    ->select('url.RoleId', 'UserClientLink.UserId')->first();
            if($subscriberUser->UserId != $request->get('Id')) {
                UserRoleLinkModel::where('UserId', $subscriberUser->UserId)
                                    ->when($subscriberUser->RoleId == UserRole::ENDUSERSUBSCRIBER, function ($query) {
                                        return $query->tap(function ($query) {
                                            $query->update(['RoleId' => UserRole::ADMIN]);
                                        });
                                    })
                                    ->when($subscriberUser->RoleId == UserRole::MANUSUBSCRIBER, function ($query) {
                                        return $query->tap(function ($query) {
                                            $query->update(['RoleId' => UserRole::MANUADMIN]);
                                        });
                                    })
                                    ->when($subscriberUser->RoleId == UserRole::SUPPLIERSUBSCRIBER, function ($query) {
                                        return $query->tap(function ($query) {
                                            $query->update(['RoleId' => UserRole::SUPPLIERADMIN]);
                                        });
                                    })
                                    ->when($subscriberUser->RoleId == UserRole::SUPPORTSUBSCRIBER, function ($query) {
                                        return $query->tap(function ($query) {
                                            $query->update(['RoleId' => UserRole::SUPPORTADMIN]);
                                        });
                                    });
                }
            self::updateUserInStripe($user);
        }
        if($url->first()) {
            $url->update(['RoleId' => $request->get('UserRoleId')]);
            $response = UserRoleLinkModel::where('UserId', $user->UserId)->first();
        } else {
            $response = UserRoleLinkModel::create([
                'UserId' => $user->UserId,
                'RoleId' => $request->get('UserRoleId'),
            ]);
        }
        // execute this method in single add team member
        if(!$request->has('isBulk') || ($request->has('isBulk') && !$request->isBulk)) {
            updateUserRedis(auth('api')->user()->UserId);
        }
        return $response;
    }

    //store permission
    public function storeRolePermission($request)
    {
        $response = RolePermissionModel::create([
            'UserRoleID' => $request->get('UserRoleId'),
            'Access' => $request->get('Access'),
        ]);
        return $response;
    }

    //store Department
    public function storeDepartment($request, $UserId)
    {
        if(isset($request->PartnerContactInvite) && $request->PartnerContactInvite) {
            $client = Client::where('ClientId', $request->ClientId)->first();
        } else {
            $client = auth('api')->user()->userClientLink->userClient;
        }

        $company = $client->companyClientLink->Company;
        $ucl = UserClientLinkModel::where(['UserId' => $UserId]);
        if($ucl->first()) {
            $ucl->update(['ClientId' => $client->ClientId, 'CompanyId' => $company->CompanyId, 'DeletedAt' => null]);
        } else {
            UserClientLinkModel::create(['UserId' => $UserId, 'ClientId' => $client->ClientId, 'CompanyId' => $company->CompanyId]);
        }

        //check if it contains the department name
        // $deptExists = DepartmentModel::where('DepartmentStatus', DepartmentModel::ACTIVE)
        //     ->where('DepartmentName', $request->DepartmentName)->where('ClientId', $client->ClientId)
        //     ->orWhere(function ($q) use ($request) {
        //         $q->where('DepartmentName', $request->DepartmentName)
        //             ->where('ClientId', UserRole::ADMIN);
        //     })->first();
        // if ($deptExists) {
        //     $department = new stdClass;
        //     $department->id = $deptExists->DepartmentId;
        // } else {
        //     $department = DepartmentModel::create(['DepartmentName' => $request->get('DepartmentName'), 'LanguageId' => 1, 'ClientId' => $client->ClientId]);
        // }
        // if ($department) {

        // }
        $response = ClientDeptLinkModel::firstOrCreate([
            'DepartmentId' => $request->DepartmentId,
            'ClientId' => $client->ClientId,
        ]);
        return $response;
    }

    //update DepartmentID
    public function updateDepartmentIdInUsers($departmentId, $userId)
    {
        $response = UserModel::where('UserId', $userId)->update([
            'ClientDeptLinkId' => $departmentId,
        ]);
        return $response;
    }

    public function updateUserInStripe($user) {
        $subscription = auth('api')->user()->userClientLink->subscription;
        if($subscription && $subscription->CustomerStripeId) {
            $this->stripe->customers->update(
                $subscription->CustomerStripeId,
                [
                    'name' => $user->FirstName . ' ' . $user->LastName,
                    'email' => $user->Email
                ]
            );
        }
    }

    /**
     * get team member
     *
     */
    public function getTeamMember($request)
    {
        $userId = auth('api')->user()->UserId;
        $company = auth('api')->user()->userClientLink;

        $userIds = [];
        if ($company->CompanyId) {
            $userIds = UserClientLinkModel::where("CompanyId", $company->CompanyId)->distinct()->pluck('UserId')->toArray();
            array_push($userIds, $userId);
        }
        // $users = UserModel::with('role', 'role.permission', 'department', 'location')
        $users = UserModel::with('department', 'location')
            ->where(function ($q) use ($request) {
                $q->where('FirstName', 'like', '%' . $request->input('Name', '') . '%')
                    ->orWhere('LastName', 'like', '%' . $request->input('Name', '') . '%')
                    ->when($request->filled('UserStatus'), function ($q) use ($request) {
                        // $q->orderBy("Technology Groups", $order);
                        $q->where('UserStatus',  $request->UserStatus);
                    });
            })->when($request->filled('Profile'), fn ($q) => $q->where(fn ($q) => $q->where('UserType', UserModel::TEAM_MEMBER)->orWhere('UserType', null)), fn ($q) => $q->where('UserType', UserModel::TEAM_MEMBER))
            ->whereIn('UserID', $userIds)
            ->orderBy('CreatedAt', "desc")
            ->paginate($request->PerPage ? $request->PerPage : UserModel::PAGE_COUNT_10);

        return $users;
    }

    /**
     * find team member
     *
     */
    public function findTeamMember($id)
    {
        $userId = auth('api')->user()->UserId;
        $company = auth('api')->user()->userClientLink;
        $userIds = [];

        if ($company->CompanyId) {
            $userIds = UserClientLinkModel::where("CompanyId", $company->CompanyId)->distinct()->pluck('UserId')->toArray();
        }

        if (in_array($id, $userIds)) {
            //department list pre-set and departments added by members
            //fetch departments which are not created by any client
            // $globalDepartmentList = DepartmentModel::where('ClientId', null)
            //                             ->where('DepartmentStatus', DepartmentModel::ACTIVE)
            //                             ->pluck('DepartmentName')->all();

            // //fetch dept ids which are created by members having same client id
            // $departmentCreatedByMembers = ClientDeptLinkModel::where('ClientId', $company->ClientId)
            //                                 ->pluck('DepartmentId')->all();

            // // find ids in dept table
            // $deptList = DepartmentModel::whereIn('DepartmentId', $departmentCreatedByMembers)
            //                 ->where('DepartmentStatus', DepartmentModel::ACTIVE)
            //                 ->pluck('DepartmentName')->all();
            // $finalList = collect($globalDepartmentList)->merge($deptList)->unique()->values()->all(); //get unique values
            $departmentList = DepartmentModel::where('DepartmentStatus', DepartmentModel::ACTIVE)
                ->where(function ($q) use ($company) {
                    $q->where('ClientId', UserRole::ADMIN)
                        ->orWhere('ClientId', $company->ClientId);
                })
                ->pluck('DepartmentName', 'DepartmentId')
                ->all();

            $teamMember = UserModel::with('role', 'department', 'department.clientDepartment', 'location')
                ->where('UserId', $id)->first();
            $teamMember->DepartmentList = $departmentList;
            return $teamMember;
        }
    }

    /**
     * delete team Member
     *
     */
    public function delete($request)
    {

        try {
            $techCount = $this->findTechs($request->Id);
            $isSubscriberUser = UserModel::join('UserRoleLink as url','url.UserId', '=', 'User.UserId')
                                    ->whereIn('url.RoleId',[
                                        UserRole::ENDUSERSUBSCRIBER,
                                        UserRole::MANUSUBSCRIBER,
                                        UserRole::SUPPLIERSUBSCRIBER,
                                        UserRole::SUPPORTSUBSCRIBER
                                        ])
                                    ->where('User.UserId', $request->Id)->first();
            if ($techCount > 0 || $isSubscriberUser) {
                return $isSubscriberUser ? ['isSubscriberUser' => true] : null;
            }
            $email = UserModel::where('UserId', $request->Id)->pluck('Email');
            UserInviteEmailModel::where('Email', $email)->update(['Status' => UserModel::DELETED]);
            UserModel::where('UserId', $request->Id)->update(['UserStatus' => UserModel::DELETED]);
            $teamMembers = findTeamMembers(auth('api')->user()->UserClientLink->ClientId, auth('api')->user()->UserId, ACTIVE);
            foreach($teamMembers as $member) {
                ExportFiles::dispatch(TEAM_MEMBER_DETAILS_SOCKET, (object)$request->all(), auth('api')->user(), DELETE, $member,[]);
            }
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * find techs and check if there is any active tech associated with member
     * fetch data from ItemAssigned, ItemTech
     */
    public function findTechs($userId)
    {
        try {
            $techStatusId = \DB::table('LifeCycleStatus')
                ->whereIn('LifeCycleStatusName', ['Inative', 'Deleted', 'Pending Inactive', 'Disposed'])
                ->pluck('LifeCycleStatusId')->toArray();
            $itemAssigned = ItemAssigned::where('UserId', $userId)->pluck('ItemAssignedId')->toArray();
            return ItemTech::whereIn('ItemAssignedId', $itemAssigned)
                    ->whereNotIn('LifeCycleStatusId', $techStatusId)
                    ->where('ItemTechStatus', ItemTech::ACTIVE)->get()->count();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function update($req, $id = null, $email = null)
    {
        try {
            $currentUserDetails = auth('api')->user();
            $id = $req->get('Id') ? $req->Id : $id;
            $user = $this->findTeamMember($id);
            $techCount = $this->findTechs($req->Id);
            if ($techCount > 0 && $req->UserStatus != $user->UserStatus) {
                return;
            }
            $response = $this->updateUserModelInfo($req, $id, $email);
            $this->storeClientRole($req, $response);
            $teamMembers = findTeamMembers(
                                            $currentUserDetails->UserClientLink->ClientId,
                                            $currentUserDetails->UserId,
                                            ACTIVE
                                        );
            if ($user->role) {
                $this->updateDepartment($req, $id);
                if(!$req->has('isBulk') || ($req->has('isBulk') && !$req->isBulk)) {
                    foreach($teamMembers as $member) {
                        ExportFiles::dispatch(TEAM_MEMBER_DETAILS_SOCKET, (object)$req->all(), $currentUserDetails, UPDATE, $member, $response);
                    }
                }
                DB::commit();
                if(!$req->has('isBulk') || ($req->has('isBulk') && !$req->isBulk)) {
                    updateUserRedis($currentUserDetails->UserId);
                }
                return $response->EmployeeId;
            }
            DB::rollBack();
            return false;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    //update team member
    //update employee id if chosen internal, otherwise dont update
    public function updateUserModelInfo($req, $id, $email = null)
    {
        try {
            $array = $req->only('FirstName', 'LastName', 'Email', 'Position', 'LocationTypeId', 'CountryIso', 'CountryCode', 'UserStatus');
            $array['MobileNo'] = str_replace([' ', '-'], '', substr($req->MobileNo, strpos($req->MobileNo, ' ') + 1, strlen($req->MobileNo) - 1));
            //if user chosen internal then, update employeeid
            if (!auth('api')->user()->userClientLink->userClient->EmployeeIdConfig) {
                $array['EmployeeId'] = $req->EmployeeId;
            }
            $token = Str::random(60);
            $user = UserModel::where('UserId', $id)->first();
            //Update when email already exist with deleted Status
            if ($user->UserStatus == UserModel::DELETED) {
                UserInviteEmailModel::create(['Email' => $req->Email, 'CompanyRoleId' => UserInviteEmailModel::DEFAULT_COMPANY_ROLE, 'Token' => $token]);
                return UserModel::updateOrCreate(['Email' => $email], $array);
            }

            if ($user) {
                if ($user->UserStatus == UserModel::INVITED) {

                    if ($user->Email !== $req->Email) {
                        $update = UserInviteEmailModel::where(['Email' => $user->Email])->update(['Status' => UserInviteEmailModel::DELETED]);
                        UserInviteEmailModel::create(['Email' => $req->Email, 'CompanyRoleId' => UserInviteEmailModel::DEFAULT_COMPANY_ROLE, 'Token' => $token]);
                        if ($update) {
                            InviteTeamMember::dispatch($req->Email, $token);
                        }
                    }
                } elseif ($user->UserStatus != UserModel::INVITED && $user->Email !== $req->Email) {
                    \DB::rollBack();
                    throw new \Exception(__('message.active_member_email_cannot_edit'));
                }

                $user->update($array);
                return DB::table('User')->where('UserId',$id)->first();
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    //update client role
    public function updateClientRole($request, $userId)
    {
        $userRole = UserRoleLinkModel::where('UserId', $userId)->first();
        $role = RolePermissionModel::where('UserRoleId', $userRole->UserRoleId)->first();
        RolePermissionModel::where('UserRoleID', $userRole->UserRoleId)->update(['UserRoleID' => $request->get('UserRoleId')]);

        if ($userRole) {
            $response = UserRoleLinkModel::where('UserId', $userId)->update(['RoleId' => $request->get('UserRoleId')]);
            return $userRole;
        }
    }

    //update permission
    public function updateRolePermission($clientRole, $request)
    {
        $role = RolePermissionModel::where('UserRoleID', $request->get('UserRoleId'))->first();
        $response = RolePermissionModel::where('UserRoleID', $clientRole->RoleId)->update([
            'Access' => $request->get('Access'),
        ]);
        return $response;
    }

    //update Department
    //fetch department using department name and clientid
    //get departmentid and update it in clientdeptlink
    public function updateDepartment($request, $UserId)
    {
        // $user = UserModel::where('UserId', $UserId)->first();
        $client = auth('api')->user()->userClientLink->userClient;
        $clientDeptLink = ClientDeptLinkModel::where(['DepartmentId' => $request->DepartmentId, 'ClientId' => $client->ClientId])->first();
        return UserModel::where('UserId', $UserId)->update(['ClientDeptLinkId' => $clientDeptLink->ClientDeptLinkId]);
    }

    //get team member according to location
    public function getTeamMemberLocation($request)
    {
        $names = explode(',', $request->Name);
        $userId = auth('api')->user()->UserId;
        $company = auth('api')->user()->userClientLink;
        $userIds = UserClientLinkModel::with('userClient')
            ->where("CompanyId", $company->CompanyId)
            ->whereHas('userClient', fn ($q) => $q->where('RoleId', $company->userClient->RoleId))
            ->distinct()
            ->pluck('UserId')->toArray();
        $users = UserModel::with('role', 'department', 'location')
            ->where(function ($q) use ($names) {
                $q->orWhereHas('location', function ($q) use ($names) {
                    $q->where(function ($q) use ($names) {
                        foreach ($names as $name) {
                            $q->orWhere('LocationTypeName', 'LIKE', '%' . $name . '%');
                        }
                    });
                });
            })->where('UserType', UserModel::TEAM_MEMBER)->whereIn('UserId', $userIds)->orderBy('CreatedAt', "desc")->paginate($request->PerPage ? $request->PerPage : UserModel::PAGE_COUNT_10);
        return $users;
    }

    //get team member according to Status

    public function getTeamMemberAccStatus($request)
    {
        $userId = auth('api')->user()->UserId;
        $company = auth('api')->user()->userClientLink;
        $userIds = UserClientLinkModel::where("CompanyId", $company->CompanyId)->distinct()->pluck('UserID')->toArray();
        if ($request->input('Status', '') == 'All') {
            $users = UserModel::with('role', 'department', 'location')->where('UserType', UserModel::TEAM_MEMBER)->whereIn('UserID', $userIds)->orderBy('CreatedAt', "desc")->paginate(UserModel::PAGE_COUNT_10);
        } else {
            $users = UserModel::with('role', 'department', 'location')
                ->where(function ($q) use ($request) {
                    $q->where('UserStatus',  $request->input('UserStatus'));
                })->where('UserType', UserModel::TEAM_MEMBER)->whereIn('UserID', $userIds)->orderBy('CreatedAt', "desc")->paginate($request->PerPage ? $request->PerPage : UserModel::PAGE_COUNT_10);
        }
        return $users;
    }

    //activiate Deactiviate Team Member

    public function activiateDeactiviateTeamMember($request, $id)
    {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            $clientId = $userClientLink->ClientId;
            $techCount = $this->findTechs($request->Id);
            if ($techCount > 0) {
                return;
            }
           $userStatus = UserModel::where('UserId', $request->Id)->update(['UserStatus' => $request->Status]);
           if($userStatus){
            $teamMembers = findTeamMembers($clientId, auth('api')->user()->UserId, ACTIVE);
            foreach($teamMembers as $member) {
                ExportFiles::dispatch(TEAM_MEMBER_DETAILS_SOCKET, (object)$request->all(), auth('api')->user(), ACTIVATE, $member);
            }
           }
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getTeamMemberPermission($request)
    {
        $userId = auth('api')->user()->UserId;
        $company = auth('api')->user()->userClientLink;
        $userIds = [];
        if ($company->CompanyId) {
            $userIds = UserClientLinkModel::where("ClientId", $company->ClientId)->distinct()->pluck('UserId')->toArray();
        }

        $roleId = $request->get('UserRoleId');
        $users = UserModel::join('UserRoleLink as url', 'url.UserId', '=', 'User.UserId')
            ->join('ClientUserModulePermission as cu', 'cu.UserRoleId', '=', 'url.RoleId')
            ->join('ModulePermission as mp', 'mp.ModulePermissionId', '=', 'cu.ModulePermissionId')
            ->where('cu.UserRoleId', $roleId)
            ->distinct()
            ->get(['mp.PermissionName', 'cu.Access'])
            ->groupBy('Access');
        $members = UserModel::join('UserRoleLink as url', 'url.UserId', '=', 'User.UserId')
            ->join('UserClientLink as ucl', 'ucl.UserId', 'User.UserId')
            ->where('url.RoleId', $roleId)
            ->where('UserStatus', '<>', ItemTech::DELETED)
            ->whereIn('User.UserId', $userIds)
            ->selectRaw('concat(FirstName, " ", LastName) as Name, Email')
            ->get()->makeHidden(['timezone', 'companytimezone', 'tzapplied']);
        $users['Members'] = $members;
        return $users;
    }

    public function getTeamMemberInAscDescOrder($request, $company = null)
    {
        try {
            $textnames = $request->LocationName;
            $statuses = $request->Profile ? explode(" ", $request->UserStatus) : $request->UserStatus;
            $company = auth('api')->user() ? auth('api')->user()->userClientLink : $company;
            $request->Sort = (array)$request->Sort;
            $userIds = [];
            if ($company->CompanyId) {
                $userIds = UserClientLinkModel::with('userClient')
                    ->where("CompanyId", $company->CompanyId)
                    ->whereHas('userClient', fn ($q) => $q->where('RoleId', $company->userClient->RoleId))
                    ->distinct()
                    ->pluck('UserId')->toArray();
            }

            $locationTypeIds = UserModel::where('UserType', UserModel::TEAM_MEMBER)->whereIn("UserId", $userIds)->distinct()->pluck('LocationTypeId')->toArray();

            // The following method is used to retrieve LifeCycleIDs ('Cancelled' and 'Disposed').
            $lifeCycleStatusIds = DB::table('LifeCycleStatus')
                ->whereIn(
                    'LifeCycleStatusName',
                    [ItemTech::CANCELLEDNAME, ItemTech::DISPOSEDNAME]
                )
                ->pluck('LifeCycleStatusId');

            if (isset($request->LocationTypeName)) {
                if ($request->get('LocationTypeName') == 1) {
                    $order = "desc";
                } elseif ($request->get('LocationTypeName') == 0) {
                    $order = "asc";
                }
                $name = "LocationTypeName";
            }

            if (isset($request->LocationTypeName)) {
                $locations = LocationModel::with(['user' => function ($q) use ($request, $statuses) {
                    $q->where(function ($q) use ($request, $statuses) {
                        $q->when((!$request->Export) ? $request->filled('UserStatus') : $request->UserStatus, function ($q) use ($statuses) {
                            $q->whereIn('UserStatus',  $statuses);
                        })
                            ->when((!$request->Export) ? $request->filled('SearchName') : $request->SearchName, function ($q) use ($request) {
                                $q->where('FirstName', 'like', '%' . $request->input('SearchName') . '%')
                                    ->orWhere('LastName', 'like', '%' . $request->input('SearchName') . '%');
                            });
                    });
                }, 'user.location', 'user.role'])
                    ->whereHas('user', function ($query) use ($request, $statuses) {
                        $query->where(function ($q) use ($request, $statuses) {
                            $q->when((!$request->Export) ? $request->filled('UserStatus') : $request->UserStatus, function ($q) use ($statuses) {
                                $q->whereIn('UserStatus',  $statuses);
                            })
                                ->when((!$request->Export) ? $request->filled('SearchName') : $request->SearchName, function ($q) use ($request) {
                                    $q->where('FirstName', 'like', '%' . $request->input('SearchName', '') . '%')
                                        ->orWhere('LastName', 'like', '%' . $request->input('SearchName', '') . '%');
                                });
                        });
                    })
                    ->where(function ($q) use ($textnames) {
                        $q->where(function ($q) use ($textnames) {
                            foreach ($textnames as $textname) {
                                $q->orWhere('LocationTypeName', 'LIKE', '%' . $textname . '%');
                            }
                        });
                    })
                    ->whereIn('LocationTypeId', $locationTypeIds)->orderBy($name, $order)->paginate($request->PerPage ? $request->PerPage : UserModel::PAGE_COUNT_10);
                return $locations;
            }
            $userData = UserModel::leftJoin('ItemAssigned', 'ItemAssigned.UserId', '=', 'User.UserId')
                ->leftJoin('ItemTech', function ($q) use ($request, $lifeCycleStatusIds){
                    $q->on('ItemAssigned.ItemAssignedId', '=', 'ItemTech.ItemAssignedId')
                        ->where('ItemTech.ItemTechStatus', ACTIVE)
                        ->when(UserRoleLinkModel::where('UserId', !$request->Export ? auth('api')->user()->UserId : $request->UserId)->first()->RoleId === UserRole::ASSET_USER, fn($q) => $q->where('ItemAssigned.UserId', !$request->Export ? auth('api')->user()->UserId : $request->UserId))
                        ->whereNotIn('ItemTech.LifeCycleStatusId', $lifeCycleStatusIds);
                })

                ->join('UserRoleLink as url', function ($q) use ($request){
                    $q->on('url.UserId', '=', 'User.UserId')
                        ->when(isset($request->BulkEdit) && $request->BulkEdit, fn($q) => $q->where('url.RoleId', '<>', UserRole::ENDUSERSUBSCRIBER ));
                })
                ->join('UserRole as ur', 'ur.UserRoleId', '=', 'url.RoleId')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'User.LocationTypeId')
                ->join('ClientDeptLink as cdl', 'cdl.ClientDeptLinkId', '=', 'User.ClientDeptLinkId')
                ->join('Department as d', 'd.DepartmentId', '=', 'cdl.DepartmentId')
                ->when($request->LocationName && count($request->LocationName) > 0, fn ($q) => $q->whereIn('lt.LocationTypeName', $request->LocationName))

                ->when((!$request->Export) ? $request->LocationName : $request->LocationName, function ($q) use ($request, $textnames) {
                    $q->whereHas('location', function ($q) use ($textnames) {

                        $q->where(function ($q) use ($textnames) {
                            $q->where(function ($q) use ($textnames) {
                                foreach ($textnames as $textname) {
                                    $q->orWhere('LocationTypeName', 'LIKE', '%' . $textname . '%');
                                }
                            });
                        });
                    });
                })

                ->when((!$request->Export) ? $request->UserStatus : $request->UserStatus, function ($q) use ($request, $statuses) {
                    $q->whereIn('UserStatus', ($request->Export) ? $statuses : $statuses);
                })
                ->when((!$request->Export) ? $request->SearchName : $request->SearchName, function ($q) use ($request) {
                    $q->whereRaw('concat(User.FirstName, " ", User.LastName) like ?', ['%' . $request->SearchName . '%']);
                })
                ->whereIn('User.UserId', $userIds)
                ->where('User.UserStatus', '<>', UserModel::DELETED)
                ->where('ur.ClientRoleId', $company->userClient->RoleId)
                ->selectRaw('User.*, count(ItemTech.ItemTechId) as AssetCount, lt.LocationTypeName as LocationName, ur.UserRoleName, ur.ClientRoleId as RoleId, url.RoleId as UserRoleId, d.DepartmentName as DepartmentName')
                ->groupByRaw(
                                'User.UserId, lt.LocationTypeName,
                                lt.LocationTypeId,
                                ur.UserRoleName,
                                ur.ClientRoleId,
                                url.RoleId'
                            );
                $sortData = array_filter($request->Sort);
                //Default sorting
                if(!count($sortData)){
                    $sortData = ['CreatedAt' => 'desc'];
                }
                foreach($sortData as $key => $value) {
                    $userData->orderBy($key, $value);
                }
                return $userData->paginate($request->PerPage ? $request->PerPage : UserModel::PAGE_COUNT_10);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * fetch external assigned Users
     */
    public function assignedUsers($request)
    {
        try {
            $userId = auth('api')->user() ? auth('api')->user()->UserId : $request->UserId;
            $clientId = UserClientLinkModel::where('UserId', $userId)->value('ClientId');
            $itemAssigned = new ItemAssigned();
            $itemAssignedData = $itemAssigned->fetchUserId($userId)->withCount('itemTech as AssetCount')
                ->when(isset($request->SearchName) && $request->SearchName !== '', function ($query) use ($request) {
                    $searchValue = "%{$request->SearchName}%";
                    $query->where(function ($query) use ($request, $searchValue) {
                        $query->whereRaw(
                            "CONCAT(ItemAssigned.FirstName, ' ', COALESCE(ItemAssigned.LastName, '')) LIKE ?",
                            [$searchValue]
                        )
                        ->orWhere('ItemAssigned.AssignedEmail', 'LIKE', $searchValue)
                        ->orWhere('ItemAssigned.AssignedEmployeeId', 'LIKE', $searchValue);
                    });
                })
                ->where('ItemAssigned.ClientId', $clientId)->where('UserId', null)
                ->selectRaw("CONCAT(ItemAssigned.FirstName, ' ', COALESCE(ItemAssigned.LastName, '')) as AssignedName")
                ->where('ItemAssignedStatus', ACTIVE)
                ->groupBy('ItemAssigned.ItemAssignedId');
                $sortData = array_filter($request->Sort);
                //Default sorting
                if(!count($sortData)){
                    $sortData = ['ItemAssignedId' => 'desc'];
                }
                foreach($sortData as $key => $value) {
                    $itemAssignedData->orderBy($key, $value);
                }
                return $itemAssignedData->paginate($request->PerPage ? $request->PerPage : ItemAssigned::PAGE_COUNT_10);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public static function updateAssignedUsers($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $err = [];
            $requiredFields = [];
            $duplicateErr = [];
            $invalidEmailErr = [];
            $validationWarning = [];
            $requiredWarnings = [];
            if (!$request->AssignedFirstName) {
                array_push($requiredFields, 'First Name');
            }
            if (!$request->AssignedLastName) {
                array_push($requiredFields, 'Last Name');
            }
            // check if name, email or employee Id is already exist
            $emailCheck = $NameCheck = $employeeIdCheck = false;
            if (!$request->AssignedEmail) {
                array_push($requiredWarnings, 'Business Email');
            } elseif (!preg_match(EMAIL_PATTERN, $request->AssignedEmail)) {
                array_push($invalidEmailErr, 'Business Email');
            } else {
                $emailCheck = ItemAssigned::where(
                    'AssignedEmail',
                    $request->AssignedEmail
                )->where('ClientId', $clientId)
                ->where('ItemAssignedId', '<>', $request->ItemAssignedId)
                ->where('ItemAssignedStatus', '<>', ItemTech::DELETED)
                ->first();
            }
            if(isset($request->AssignedLastName) && isset($request->AssignedFirstName)) {
                $NameCheck = ItemAssigned::where('LastName', $request->AssignedLastName)
                ->where('FirstName', $request->AssignedFirstName)
                ->where('ClientId', $clientId)
                ->where('ItemAssignedId', '<>', $request->ItemAssignedId)
                ->where('ItemAssignedStatus', '<>', ItemTech::DELETED)->first();
            }
            if (!$request->AssignedEmployeeId) {
                array_push($requiredWarnings, 'Employee Id');
            } else {
                $employeeIdCheck = ItemAssigned::where(
                    'AssignedEmployeeId',
                    $request->AssignedEmployeeId
                )->where('ClientId', $clientId)
                ->where('ItemAssignedId', '<>', $request->ItemAssignedId)
                ->where('ItemAssignedStatus', '<>', ItemTech::DELETED)->first();
            }
            if($NameCheck && $emailCheck && $employeeIdCheck) {
                array_push($duplicateErr,
                __('message.already_exists',
                ['name' => 'Same user name, email & employee Id'])
            );
            } elseif ($NameCheck && $emailCheck && !$employeeIdCheck) {
                array_push($duplicateErr,
                __('message.already_exists',
                ['name' => 'Same user name & email'])
            );
            } elseif ($NameCheck && (!$emailCheck && $request->AssignedEmail != null) && !$employeeIdCheck) {
                array_push($validationWarning,
                __('message.already_exists',
                ['name' => 'Same user name'])
            );
            }elseif ($NameCheck && !$emailCheck && !$employeeIdCheck) {
                array_push($duplicateErr,
                __('message.already_exists',
                ['name' => 'Same user name'])
            );
            } 
            elseif ($NameCheck && !$emailCheck && $employeeIdCheck) {
                array_push($duplicateErr,
                __('message.already_exists',
                ['name' => 'Same user name & employee Id'])
            );
            } elseif (!$NameCheck && $emailCheck && $employeeIdCheck) {
                array_push($validationWarning,
                __('message.assigned_user_exist_combined_warning',
                ['name' => 'email & employee Id'])
            );
            } elseif (!$NameCheck && $emailCheck && !$employeeIdCheck) {
                array_push($validationWarning,
                __('message.assigned_user_exist_combined_warning',
                ['name' => 'email'])
            );
            } elseif (!$NameCheck &&!$emailCheck && $employeeIdCheck) {
                array_push($validationWarning,
                __('message.assigned_user_exist_combined_warning',
                ['name' => 'employee Id'])
            );
            }
            if (count($requiredFields)) {
                array_push($err,
                __('message.combined_required_field_validation',
                ['name' => implode(', ', $requiredFields)])
            );
            }
            if (count($invalidEmailErr)) {
                array_push($err, __('message.invalid_email'));
            }
            if (count($duplicateErr)) {
                array_push($err, implode(', ', $duplicateErr));
            }
            if (count($requiredWarnings)) {
                array_push($validationWarning,
                __('message.warnings_field_validation',
                ['name' => implode(', ', $requiredWarnings)])
            );
            }
                
            if(
                (
                    $NameCheck ||
                    $emailCheck ||
                    $employeeIdCheck ||
                    count($err) ||
                    count($validationWarning)
                ) &&
                !$request->Force
            ) {
                return [
                    'exists' => true,
                    'message' => "Validation Error",
                    'status' => count($err) > 0 ?  JsonResponse::HTTP_INTERNAL_SERVER_ERROR :JsonResponse::HTTP_OK,
                    'validation error' => implode(', ', $err),
                    'validation warning' => implode(', ', $validationWarning)
                ];
            }
            //if user deleted and same data comes in then update its status to active
            $isUserPresent = ItemAssigned::where([
                'FirstName' => $request->AssignedFirstName,
                'LastName' => $request->AssignedLastName,
                'AssignedEmail' => $request->AssignedEmail,
                'AssignedEmployeeId' => $request->AssignedEmployeeId,
                'UserId' => $request->UserId,
                'ClientId' => $clientId,
                'ItemAssignedStatus' => ItemTech::DELETED
            ])->first();
            if($isUserPresent) {
                return ItemAssigned::where(
                    'ItemAssignedId',
                    $isUserPresent->ItemAssignedId
                )->update(['ItemAssignedStatus' => ACTIVE]);
            }
            //update if itemassigend id is present else create new user
            return ItemAssigned::updateOrCreate(
                ['ItemAssignedId' => $request->ItemAssignedId],
                [
                    'FirstName' => $request->AssignedFirstName,
                    'LastName' => $request->AssignedLastName,
                    'AssignedEmail' => $request->AssignedEmail,
                    'AssignedEmployeeId' => $request->AssignedEmployeeId,
                    'UserId' => $request->UserId,
                    'ClientId' => $clientId,
                ]
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function deleteAssignedUsers($request)
    {
        $clientId = auth('api')->user()->userClientLink->ClientId;

        $assignedUser = ItemAssigned::join('ItemTech', 'ItemTech.ItemAssignedId', 'ItemAssigned.ItemAssignedId')
            ->where('ItemAssigned.ItemAssignedId', $request->ItemAssignedId)
            ->where('ItemAssigned.ClientId', $clientId)
            ->where('ItemAssigned.UserId', null)
            ->get();
        if ($assignedUser->isEmpty()) {
            return ItemAssigned::where('ItemAssignedId', $request->ItemAssignedId)
                ->where('ClientId', $clientId)
                ->update(['ItemAssignedStatus' => ItemAssigned::DELETED]);
        }
    }

    /**
     * validate bulk team member
     */
    public function validateBulk($request)
    {
        try {
            $members = [];
            $userClientLink = auth('api')->user()->userClientLink;
            $clientId = $userClientLink->ClientId;
            $userIds = UserClientLinkModel::where(
                'ClientId',
                $clientId
            )->pluck('UserId')
            ->all(); // get all users associated with that clientid
            $departments = array_map(fn ($q) =>
                strtolower($q->DepartmentName), (new OrganizationService()
            )->getAction($request, 'getPreSetAndCustomDepartmentsList'));

            $locations = (new Location())
                ->getAction($request, 'getLocationDropdown')
                ->pluck('LocationTypeName')
                ->map(fn ($v) => strtolower($v))->toArray();

            $request->merge(['ClientRoleId' => $userClientLink->userClient->RoleId]);
            $userRoles = (new Setting())
                ->getAction($request, 'getUserRoles')
                ->pluck('UserRoleName')
                ->map(fn ($v) => strtolower($v))->toArray();

            $employeeIdConfig = $userClientLink->userClient->EmployeeIdConfig;
            $employeeIdsInGrid = [];
            $employeeEmailsInGrid = [];
            foreach ($request->Members as $member) {
                $member = (object)$member;
                $validationError = [];
                $requiredFields = [];
                $requiredWarnings = [];
                $invalidErr = [];
                $existErr = [];
                $validationWarning = [];
                // Check If array keys are exists or not
                $member->FirstName ??= null;
                $member->LastName ??= null;
                $member->EmployeeId ??= null;
                $member->CountryCode ??= null;
                $member->MobileNo ??= null;
                $member->BusinessEmail ??= null;
                $member->Position ??= null;
                $member->DepartmentName ??= null;
                $member->MemberLocation ??= null;
                $member->MemberRole ??= null;

                // mandatory first name
                if (!$member->FirstName) {
                    array_push($requiredFields, 'First Name');
                }

                // mandatory last name
                if (!$member->LastName) {
                    array_push($requiredFields, 'Last Name');
                }

                // manual employeeid but still empty
                if (!$member->EmployeeId && !$employeeIdConfig) {
                    array_push($requiredFields, 'Employee ID');
                }

                // employeeid entered but not unique
                $employeeIds = UserModel::whereIn('UserId', $userIds)
                                            ->when(isset($member->UserId),
                                                fn($q) => $q->where('UserId', '<>', $member->UserId))
                                            ->pluck('EmployeeId', 'UserId')->map(fn ($v) => strtolower($v))->toArray();
                if ($member->EmployeeId) {
                    if ((in_array(
                        strtolower($member->EmployeeId), $employeeIds)) ||
                        array_key_exists($member->EmployeeId, $employeeIdsInGrid)) {
                        array_push($existErr, 'Employee ID');
                    }

                    $employeeIdsInGrid[$member->EmployeeId] = true;
                }

                // mandatory country code
                if (!$member->CountryCode) {
                    array_push($requiredFields, 'Country Code');
                } elseif(!preg_match(COUNTRY_CODE_REGEX, $member->CountryCode)) {
                    array_push($invalidErr, 'Country Code');
                }

                // mandatory mobile number
                if (!$member->MobileNo) {
                    array_push($requiredFields, 'Mobile Number');
                } elseif (!preg_match(MOBILE_REGEX, $member->MobileNo)) {
                    array_push($invalidErr, 'Mobile Number');
                }

                // mandatory email
                if (!$member->BusinessEmail) {
                    array_push($requiredFields, 'Business Email');
                } else {
                    $user = UserModel::where('Email', $member->BusinessEmail)
                                    ->when(isset($member->UserId), fn($q) => $q->where('UserId', '<>', $member->UserId))
                                    ->whereIn('UserStatus', [ACTIVE, UserModel::INVITED])->first();
                    $userCompany = CompanyContact::where('ContactEmail', $member->BusinessEmail)
                        ->where('CompanyId', '<>', $userClientLink->CompanyId)
                        ->first();
                    $match = false;
                    foreach (getCompanyDomains() as $domain) {
                        if (str_ends_with($member->BusinessEmail, $domain)) {
                            $match = true;
                            break;
                        }
                    }

                    if (!$match) {
                        array_push($validationError,
                            __('validation.ends_with',
                                ['attribute' => 'Business Domain', 'values' => implode(',', getCompanyDomains()
                        )]));
                    }

                    $data = checkDomainBlacklisted(
                            substr($member->BusinessEmail,
                                strpos($member->BusinessEmail, '@') + 1),
                            $member->BusinessEmail);
                    if (!$data[0]) {
                        array_push($validationError, $data[1]);
                    }

                    if ($user || $userCompany || array_key_exists($member->BusinessEmail, $employeeEmailsInGrid)) {
                        array_push($existErr, 'Business Email');
                    }

                    $employeeEmailsInGrid[$member->BusinessEmail] = true;
                }

                if(isset($member->UserId)) {
                    $user = UserModel::where('UserId', $member->UserId)->first();
                    if ($user) {
                        if ($user->UserStatus != UserModel::INVITED && $user->Email != $member->Email) {
                            array_push($validationError, __('message.active_member_email_cannot_edit'));
                        }
                    }
                }

                // optional position/title
                if (!$member->Position) {
                    array_push($requiredWarnings, 'Position/Title');
                }

                // madatory department
                if (!$member->DepartmentName) {
                    array_push($requiredFields, 'Department');
                } else if (!in_array(strtolower($member->DepartmentName), $departments)) {
                    array_push($invalidErr, 'Department');
                }

                // madatory member location
                if (!$member->MemberLocation) {
                    array_push($requiredFields, 'Location');
                } else if (!in_array(strtolower($member->MemberLocation), $locations)) {
                    array_push($invalidErr, 'Location');
                }

                // madatory member role
                if (!$member->MemberRole) {
                    array_push($requiredFields, 'Member Role');
                } elseif (!in_array(strtolower($member->MemberRole), $userRoles) ||
                    str_ends_with(strtolower($member->MemberRole), 'subscriber')) {
                    array_push($invalidErr, 'Member Role');
                }

                if (count($requiredFields)) {
                    array_push($validationError,
                        __('message.combined_required_field_validation',
                        ['name' => implode(', ', $requiredFields)]));
                }
                if (count($invalidErr)) {
                    array_push($validationError, __('message.is_invalid', ['name' => implode(', ', $invalidErr)]));
                }
                if (count($existErr)) {
                    array_push($validationError, __('message.already_exists', ['name' => implode(', ', $existErr)]));
                }
                if (count($requiredWarnings)) {
                    array_push($validationWarning,
                        __('message.warnings_field_validation',
                            ['name' => implode(', ', $requiredWarnings)]
                    ));
                }

                $member->validationErrors = implode(', ', $validationError);
                $member->validationWarnings = implode(', ', $validationWarning);
                $member->Upload = !count($validationError) ? __('message.upload_prepared') : "";

                array_push($members, $member);
            }

            return $members;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * create bulk team members
     */
    public function createBulk($request)
    {
        try {
            $members = [];
            $userClientLink = auth('api')->user()->userClientLink;
            $clientId = $userClientLink->ClientId;
            $clientRoleId = $userClientLink->userClient->clientRole->ClientRoleId;
            $userIds = UserClientLinkModel::where('ClientId', $clientId)->pluck('UserId')->toArray();

            foreach ($request->Members as $member) {
                if (!array_key_exists('validationErrors', $member) || (array_key_exists('validationErrors', $member) && !$member['validationErrors'])) {
                    $departmentId = DepartmentModel::where('DepartmentName', $member['DepartmentName'])
                                                        ->whereIn('ClientId', [$clientId, UserRole::ADMIN])->first()->DepartmentId;
                    $roleId = UserRole::where('UserRoleName', $member['MemberRole'])->where('ClientRoleId', $clientRoleId)->first()->UserRoleId;
                    $location = LocationType::join('AddressBook as ab', 'ab.LocationTypeId', '=', 'LocationType.LocationTypeId')
                        ->where(['LocationTypeName' => $member['MemberLocation']])
                        ->whereIn('UserId', $userIds)->first();

                    $request->merge(array_merge($member, ['LocationTypeId' => $location->LocationTypeId, 'DepartmentId' => $departmentId, 'UserRoleId' => $roleId, 'CountryIso' => $member['CountryISO'], 'Email' => (array_key_exists('UserId', $member) && $member['UserId']) ? $member['Email'] : $member['BusinessEmail'], 'MobileNo' => ' '.$member['MobileNo'], 'isBulk' => true]));
                    $employeeId = (array_key_exists('UserId', $member) && $member['UserId']) ? $this->update($request, $member['UserId']) : $this->store($request);
                    $member['EmployeeId'] =  $employeeId;
                    $member['Upload'] = __('message.upload_success');
                } else {
                    $member['Upload'] = __('message.upload_failed');
                }
                array_push($members, $member);
            }

            $teamMembers = findTeamMembers($clientId, null, ACTIVE);
            updateUserRedis(auth('api')->user()->UserId);
            foreach($teamMembers as $member) {
                ExportFiles::dispatch(TEAM_MEMBER_DETAILS_SOCKET, (object)$request->all(), auth('api')->user(), BULK, $member);
            }
            return $members;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * Resend Team member invitation link
     */
    public function resendTeamMemberInvite($request)
    {
        try {
            $token    = Str::random(60);
            $email    = $request->Email;
            $mailType = TEAM_MEMBER_INVITE;
            // Find previous resend-link
            $invite = UserInviteEmailModel::where([
                'Email'    => $email,
                'MailType' => $mailType
            ])->latest('CreatedAt')->first();
            if (!$invite) {
                // If not exists,then mark all tokens associated with this email as deleted
                UserInviteEmailModel::where(['Email' => $email])->update(['Status' => UserInviteEmailModel::DELETED]);
            }else{
                // If exists,then mark previous token associated with this email as deleted
                $invite->update(['Status' => UserInviteEmailModel::DELETED]);
            }
            // Create a new token
            $data = UserInviteEmailModel::create([
                    'CompanyRoleId' => '1',
                    'MailType'      => $mailType,
                    'UserType'      => UserInviteEmailModel::TeamMember,
                    'Email'         => $email,
                    'Token'         => $token,
                    'Status'        => UserInviteEmailModel::ACTIVE
                ]);
            // Resend email for team member invitation
            InviteTeamMember::dispatch($data->Email, $token);
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * validate assigned users information
     */
    public static function validateBulkAssignedUsers($request){
        try {
            $res = [];
            $upload = true;
            $assignedUsersArray = [];
            foreach ($request->AssignedUsers as $key => $data) {
                $err = [];
                $requiredFields = [];
                $duplicateErr = [];
                $invalidEmailErr = [];
                $validationWarning = [];
                $requiredWarnings = [];
                $data = (object)$data;

                // Check if array keys exist or not.
                $data->FirstName ??= null;
                $data->LastName ??= null;
                $data->AssignedEmail ??= null;
                $data->AssignedEmployeeId ??= null;


                if (!$data->FirstName) {
                    array_push($requiredFields, 'First Name');
                    $upload = false;
                }
                $isNameExist = false;
                if (!$data->LastName) {
                    array_push($requiredFields, 'Last Name');
                }
                
                if($data->FirstName && $data->LastName) {
                    //check assigned user if it is already exists in the db
                    $nameCheck = ItemAssigned::where('ClientId', auth('api')->user()->userClientLink->ClientId)
                    ->where('LastName', $data->LastName)
                    ->where('FirstName', $data->FirstName)
                    ->when(
                        isset($data->ItemAssignedId),
                        fn($q) => $q->where('ItemAssignedId', '<>', $data->ItemAssignedId)
                    )->where('ItemAssignedStatus', '<>', ItemAssigned::DELETED)
                    ->when(
                        isset($data->ItemAssignedId),
                            fn($q) => $q->where('ItemAssignedId', '<>', $data->ItemAssignedId)
                    )->first();

                    // Check if Full name already exists in the grid itself
                    $isNameExistInGrid = array_filter($assignedUsersArray, function($value) use ($data) {
                        $lastNameMatched = $value->LastName == $data->LastName;
                        $firstNameMatched = $value->FirstName == $data->FirstName;
                        if ($lastNameMatched && $firstNameMatched) {
                            return true;
                        }
                    });
                    if ($nameCheck || count($isNameExistInGrid)) {
                        $isNameExist = true;
                    }
                }
                $isEmailExist = false;
                if (!$data->AssignedEmail) {
                    array_push($requiredWarnings, 'Business Email');
                } elseif (!preg_match(EMAIL_PATTERN, $data->AssignedEmail)) {
                    array_push($invalidEmailErr, 'Business Email');
                    $upload = false;
                } else {
                    $emailCheck = ItemAssigned::where(
                        'AssignedEmail',
                        $data->AssignedEmail
                    )->where('ClientId', auth('api')->user()->userClientLink->ClientId)
                    ->where('ItemAssignedStatus', '<>', ItemAssigned::DELETED)
                    ->when(
                        isset($data->ItemAssignedId),
                        fn($q) => $q->where('ItemAssignedId', '<>', $data->ItemAssignedId)
                    )->first();
                    // Check if email already exists in the grid itself
                    $isEmailExistInGrid = array_filter($assignedUsersArray, function($value) use ($data) {
                        $isMatched = $value->AssignedEmail == $data->AssignedEmail;
                        if($isMatched) {
                            return $isMatched;
                        }
                    });
                    if ($emailCheck || count($isEmailExistInGrid)) {
                        $isEmailExist = true;
                    }
                }
                $isEmployeeIdExist = false;
                if (!$data->AssignedEmployeeId) {
                    array_push($requiredWarnings, 'Employee Id');
                } else {
                    $employeeIdCheck = ItemAssigned::where(
                            'AssignedEmployeeId',
                            $data->AssignedEmployeeId
                    )->where('ClientId', auth('api')->user()->userClientLink->ClientId)
                    ->where('ItemAssignedStatus', '<>', ItemAssigned::DELETED)
                    ->when(
                        isset($data->ItemAssignedId),
                        fn($q) => $q->where('ItemAssignedId', '<>', $data->ItemAssignedId)
                    )->first();
                    // Check if employeeId already exists in the grid itself
                    $isEmployeeIdExistInGrid = array_filter($assignedUsersArray, function($value) use ($data) {
                        $isMatched = $value->AssignedEmployeeId == $data->AssignedEmployeeId;
                        if($isMatched) {
                            return $isMatched;
                        }
                    });
                    if ($employeeIdCheck || count($isEmployeeIdExistInGrid)) {
                        $isEmployeeIdExist = true;
                    }
                }

                if($isNameExist && $isEmailExist && $isEmployeeIdExist) {
                    array_push($duplicateErr,
                    __('message.already_exists',
                    ['name' => 'Same user name, email & employee Id'])
                );
                } elseif ($isNameExist && $isEmailExist && !$isEmployeeIdExist) {
                    array_push($duplicateErr,
                    __('message.already_exists',
                    ['name' => 'Same user name & email'])
                );
                } elseif ($isNameExist && (!$isEmailExist && $data->AssignedEmail != null) && !$isEmployeeIdExist) {
                    array_push($validationWarning,
                    __('message.already_exists',
                    ['name' => 'Same user name'])
                );
                }elseif ($isNameExist && !$isEmailExist && !$isEmployeeIdExist) {
                    array_push($duplicateErr,
                    __('message.already_exists',
                    ['name' => 'Same user name'])
                );
                } 
                elseif ($isNameExist && !$isEmailExist && $isEmployeeIdExist) {
                    array_push($duplicateErr,
                    __('message.already_exists',
                    ['name' => 'Same user name & employee Id'])
                );
                } elseif (!$isNameExist && $isEmailExist && $isEmployeeIdExist) {
                    array_push($validationWarning,
                    __('message.assigned_user_exist_combined_warning',
                    ['name' => 'email & employee Id'])
                );
                } elseif (!$isNameExist && $isEmailExist && !$isEmployeeIdExist) {
                    array_push($validationWarning,
                    __('message.assigned_user_exist_combined_warning',
                    ['name' => 'email'])
                );
                } elseif (!$isNameExist &&!$isEmailExist && $isEmployeeIdExist) {
                    array_push($validationWarning,
                    __('message.assigned_user_exist_combined_warning',
                    ['name' => 'employee Id'])
                );
                }
                array_push($assignedUsersArray, $data);
                
                if (count($requiredFields)) {
                    array_push($err,
                    __('message.combined_required_field_validation',
                    ['name' => implode(', ', $requiredFields)])
                );
                }
                if (count($invalidEmailErr)) {
                    array_push($err, __('message.invalid_email'));
                }
                if (count($duplicateErr)) {
                    array_push($err, implode(', ', $duplicateErr));
                }
                if (count($requiredWarnings)) {
                    array_push($validationWarning,
                    __('message.warnings_field_validation',
                    ['name' => implode(', ', $requiredWarnings)])
                );
                }

                if ($request->Upload && !count($err)) {
                    array_push($res, $data);
                    $data->Upload = __('message.upload_prepared');
                    $data->ValidationErrors = "";
                    $data->ValidationWarnings = implode(', ', $validationWarning);
                } else {
                    $data->Upload = !count($err) ? __('message.upload_prepared') : null;
                    $data->ValidationErrors = count($err) ? implode(', ', $err) : "";
                    $data->ValidationWarnings = implode(', ', $validationWarning);
                    array_push($res, $data);
                }
            }
            return ['data' => $res, 'Upload' => $upload];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

     /**
     * insert assigned users bulk import data
     */
    public static function insertBulkAssignedUsers($request)
    {
        try {
            $res = [];
            foreach($request->AssignedUsers['data'] as $data) {
                if(!$data['ValidationErrors']) {
                    $req = new Request;
                    $req->merge($data);
                    $req->merge(['AssignedFirstName' => $data['FirstName']]);
                    $req->merge(['AssignedLastName' => $data['LastName']]);
                    $updateRes = (object) self::updateAssignedUsers($req);
                    if (is_a($updateRes, 'App\Models\Technology\ItemAssigned')){
                        $data = (object)$data;
                        $data->Upload = __('message.upload_success');
                    }
                    else {
                        $data = (object)$data;
                        $data->Upload = __('message.upload_failed');
                    }
                } else {
                    $data = (object)$data;
                    $data->Upload = __('message.upload_failed');
                }
                array_push($res, $data);
            }
            $users = findTeamMembers(auth('api')->user()->userClientLink->ClientId, null, ACTIVE);
            foreach ($users as $user) {
                ExportFiles::dispatch(ASSIGNED_USERS, [], auth('api')->user(), BULK, $user);
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * Retrieve the listing of asset history for a particular team member or assigned user.
     */
    public static function getAssetHistory($request)
    {
        try {
            // Getting sorting values
            $sort = json_decode($request->Sort, true);
            $sortingColumn = 'LogCreatedAt';
            $sortingDirection = 'desc';
            if (count($sort)) {
                foreach ($sort as $key => $value) {
                    if (!empty($value)) {
                        $sortingColumn = $key;
                        $sortingDirection = $value;
                        break;
                    }
                }
            }

            // Check if request for Team member or Assigned users
            $itemAssignedId = isset($request->userId) && $request->userId
                ? ItemAssigned::where('UserId', $request->userId)->value('ItemAssignedId')
                : $request->itemAssignedId;

            // Fetch corresponding data with ItemAssignedId
            // using default value as there be data with null value in database
            return ItemTechLog::where('ItemTechLog.OldEntityId', $itemAssignedId ?? '$$')
                ->join('ItemTech as it', 'it.ItemTechId', '=', 'ItemTechLog.ItemTechId')
                ->join('TechGroup as tg', 'tg.TechGroupId', '=', 'it.TechGroupId')
                ->join('v_BrandProductMaster as v_bpm', 'v_bpm.BrandProductId', '=', 'it.BrandProductId')
                ->when(isset($request->SearchInput) && $request->SearchInput !== '',  function ($q) use ($request) {
                    $q->where(
                        fn ($q) => $q->where('v_bpm.BrandName', 'like', "%{$request->SearchInput}%")
                            ->orWhere('v_bpm.ProductDescription', 'like', "%{$request->SearchInput}%")
                            ->orWhere('v_bpm.ProductId', 'like', "%{$request->SearchInput}%")
                            ->orWhere('it.AssetId', 'like', "%{$request->SearchInput}%")
                    );
                })
                ->selectRaw(
                    'it.ItemTechId,
                    it.TechGroupId,
                    it.BrandId,
                    it.BrandProductId,
                    it.AssetId,
                    ItemTechLog.LogCreatedAt,
                    tg.GroupName,
                    v_bpm.BrandName,
                    v_bpm.ProductDescription,
                    v_bpm.ProductFeatures,
                    v_bpm.ProductId'
                )
                ->orderBy($sortingColumn, $sortingDirection)
                ->paginate($request->PerPage ? $request->PerPage : ItemTech::PAGE_COUNT_10);
        } catch (\Exception $e) {
            \Log::error($e->getMessage());
            throw new \Exception($e->getMessage());
        }
    }
}