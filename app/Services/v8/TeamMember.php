<?php

namespace App\Services\v8;

use App\Events\v8\ExportFiles;
use App\Jobs\v8\InviteTeamMember;
use App\Models\{
    User\UserClientLink as UserClientLinkModel,
    User\User as UserModel,
    User\UserRoleLink as UserRoleLinkModel,
    User\UserInviteEmail as UserInviteEmailModel,
    RolePermission as RolePermissionModel,
    Clients\ClientDeptLink as ClientDeptLinkModel,
    Department as DepartmentModel,
    LocationType as LocationModel,
};
use App\Models\Clients\Client;
use Carbon\Carbon;
use Illuminate\Support\Str;
use App\Models\Company\CompanyContact;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Models\Technology\ItemTechLog;
use App\Models\User\UserRole;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Services\Traits\v8\TeamMemberTrait;

/** php:S112 is Used to ignore the throw Generic exception sonar error
 * php:S1448 is ued to ignore the Classes should not have too many methods sonar issue
* @SuppressWarnings("php:S112","php:S1448")
*/
class TeamMember {
    use TeamMemberTrait;
    /**
     * @var \Stripe\StripeClient
     */
    protected $stripe;

    protected $fileName = 'TeamMemberService';

    public function __construct()
    {
        $this->stripe = new \Stripe\StripeClient(config('app.STRIPE_SECRET'));
    }

    /** This is Used to ignore the too many return statement issue
    * @SuppressWarnings("php:S1142")
    */
    public function store($req) {
        try {
            // Check if the request is for converting an assignee to a team member.
            // If the "Id" key is present in the request, it indicates a conversion request.
            $itemAssignedId = $this->extractItemAssignedId($req);
            $employeeId = null;
            DB::beginTransaction();
            $user = $this->storeUserModelInfo($req);
            if (!($user) || ($user && !$user->UserId)) {
                DB::rollBack();
                return false;
            }
            $clientRole = $this->storeClientRole($req, $user);
            if (!($clientRole) || ($clientRole && !$clientRole->RoleId)) {
                DB::rollBack();
                return false;
            }
            $department = $this->storeDepartment($req, $user->UserId);
            if (!($department) || ($department && !$department->ClientDeptLinkId)) {
                DB::rollBack();
                return false;
            }
            $client = $this->getClient($req);
            $employeeConfig = $client->EmployeeIdConfig;
            if ($employeeConfig && !$req->EmployeeId) {
                $employeeId = $this->updateEmployeeId($user->UserId);
            }
            $this->updateDepartmentIdInUsers($department->ClientDeptLinkId, $user->UserId);
            $token = Str::random(60);
            $userInvite = $this->createOrUpdateUserInvite($req, $token);
            if ($userInvite) {
                InviteTeamMember::dispatch($req->Email, $token);
                getHelperFunctions()->logEmailSent('TeamMember-store', $req->Email, null);
            }
            $teamMembers = $this->getTeamMembers($req, $client);
            $this->sendTeamMemberNotifications($req, $teamMembers, $user);
            $this->handleAssigneeConversion($req, $itemAssignedId, $user);
            DB::commit();
            return $this->getUserStoreResponse($req, $employeeId, $user);
        } catch (Exception $e) {
            throw new Exception($e->getMessage() . "****store::{$this->fileName}");
        }
    }

    //store team member with employee id if chosen internal
    //else store userid + departmentid if chosen system generated
    public function storeUserModelInfo($req) {
        try {
            $req->merge([
                "UserStatus" => UserModel::INVITED,
                "UserType" => UserModel::TEAM_MEMBER,
                "MobileNo" => str_replace(
                    [' ', '-'],
                    '',
                    substr(
                        $req->MobileNo,
                        strpos($req->MobileNo, ' ') + 1,
                        strlen($req->MobileNo) - 1
                    )
                )
            ]);

            // Added this condition as now as partner is sending registering request for non logged-in user
            if (isset($req->PartnerContactInvite) && $req->PartnerContactInvite) {
                $employeeConfig = Client::where('ClientId', $req->ClientId)->first()->EmployeeIdConfig;
            } else {
                $employeeConfig = auth('api')->user()->userClientlink->userClient->EmployeeIdConfig;
            }

            if ($employeeConfig && !$req->EmployeeId) {
                $array = $req->only(
                    'FirstName',
                    'LastName',
                    'MobileNo',
                    'Email',
                    'Position',
                    'LocationTypeId',
                    'CountryIso',
                    'UserStatus',
                    'UserType',
                    'CountryCode'
                );
                $array['EmployeeId'] = '1'; // Dummy, it will be updated
            } else {
                $array = $req->only(
                    'FirstName',
                    'LastName',
                    'MobileNo',
                    'Email',
                    'Position',
                    'LocationTypeId',
                    'EmployeeId',
                    'CountryIso',
                    'UserStatus',
                    'UserType',
                    'CountryCode'
                );
            }

            // Check Email in user where status is deleted then update itself
            $emailPresent = DB::table('User')
                ->where('Email', $req->Email)
                ->where('UserStatus', UserModel::DELETED)
                ->first();

            if ($emailPresent) {
                // Update the user and user status on the same email id
                $req->UserStatus = UserModel::DELETED;
                $this->update($req, $emailPresent->UserId, $emailPresent->Email);

                return DB::table('User')->where('Email', $req->Email)->first();
            }

            return UserModel::create($array);
        } catch (Exception $e) {
            throw new Exception($e->getMessage() . "****storeUserModelInfo::{$this->fileName}");
        }
    }

    //update employeeid as combination of userid + clientdepartmentlinkid if chosen external
    //update in user table
    public function updateEmployeeId($userId) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;

            UserModel::where('UserId', $userId)
                ->update(['EmployeeId' => $clientId . "" . $userId]);

            return $clientId . "" . $userId;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****updateEmployeeId::{$this->fileName}"
            );
        }
    }

    //store client role
    public function storeClientRole($request, $user) {
        try {
            $url = UserRoleLinkModel::where('UserId', $user->UserId);
            if (in_array($request->get('UserRoleId'), [
                UserRole::ENDUSERSUBSCRIBER,
                UserRole::MANUSUBSCRIBER,
                UserRole::SUPPLIERSUBSCRIBER,
                UserRole::SUPPORTSUBSCRIBER
            ])) {
                $client = auth('api')->user()->userClientLink->userClient;
                $subscriberUser = UserClientLinkModel::leftJoin(
                    'UserRoleLink as url',
                    'url.UserId',
                    '=',
                    'UserClientLink.UserId'
                )->whereIn('url.RoleId', [
                    UserRole::ENDUSERSUBSCRIBER,
                    UserRole::MANUSUBSCRIBER,
                    UserRole::SUPPLIERSUBSCRIBER,
                    UserRole::SUPPORTSUBSCRIBER
                ])->where('UserClientLink.ClientId', $client->ClientId)
                    ->select('url.RoleId', 'UserClientLink.UserId')->first();
                if ($subscriberUser->UserId != $request->get('Id')) {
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
            if ($url->first()) {
                $url->update(['RoleId' => $request->get('UserRoleId')]);
                $response = UserRoleLinkModel::where('UserId', $user->UserId)->first();
            } else {
                $response = UserRoleLinkModel::create([
                    'UserId' => $user->UserId,
                    'RoleId' => $request->get('UserRoleId'),
                ]);
            }
            // execute this method in single add team member
            if (!$request->has('isBulk') || ($request->has('isBulk') && !$request->isBulk)) {
                updateUserRedis(auth('api')->user()->UserId);
            }
            return $response;
        } catch (Exception $e) {
            throw new Exception($e->getMessage() . "****storeClientRole::{$this->fileName}");
        }
    }

    //store permission
    public function storeRolePermission($request) {
        try {
            return RolePermissionModel::create([
                'UserRoleID' => $request->get('UserRoleId'),
                'Access' => $request->get('Access'),
            ]);
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****storeRolePermission::{$this->fileName}"
            );
        }
    }

    //store Department
    public function storeDepartment($request, $userId) {
        try {
            if (isset($request->PartnerContactInvite) && $request->PartnerContactInvite) {
                $client = Client::where('ClientId', $request->ClientId)->first();
            } else {
                $client = auth('api')->user()->userClientLink->userClient;
            }

            $company = $client->companyClientLink->Company;

            $ucl = UserClientLinkModel::where(['UserId' => $userId]);

            if ($ucl->first()) {
                $ucl->update([
                    'ClientId' => $client->ClientId,
                    'CompanyId' => $company->CompanyId,
                    'DeletedAt' => null
                ]);
            } else {
                UserClientLinkModel::create([
                    'UserId' => $userId,
                    'ClientId' => $client->ClientId,
                    'CompanyId' => $company->CompanyId
                ]);
            }

            return ClientDeptLinkModel::firstOrCreate([
                'DepartmentId' => $request->DepartmentId,
                'ClientId' => $client->ClientId,
            ]);
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****storeDepartment::{$this->fileName}"
            );
        }
    }


    //update DepartmentID
    public function updateDepartmentIdInUsers($departmentId, $userId) {
        try {
            return UserModel::where('UserId', $userId)
                ->update([
                    'ClientDeptLinkId' => $departmentId,
                ]);
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****updateDepartmentIdInUsers::{$this->fileName}"
            );
        }
    }

    public function updateUserInStripe($user) {
        try {
            $subscription = auth('api')->user()->userClientLink->subscription;

            if ($subscription && $subscription->CustomerStripeId) {
                $this->stripe->customers->update(
                    $subscription->CustomerStripeId,
                    [
                        'name' => $user->FirstName . ' ' . $user->LastName,
                        'email' => $user->Email
                    ]
                );
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****updateUserInStripe::{$this->fileName}"
            );
        }
    }

    /**
     * get team member
     */
    public function getTeamMember($request) {
        try {
            $user = auth('api')->user();
            $userId = $user->UserId;
            $company = $user->userClientLink;

            $userIds = [];
            if ($company->CompanyId) {
                $userIds = UserClientLinkModel::where("CompanyId", $company->CompanyId)
                    ->distinct()
                    ->pluck('UserId')
                    ->toArray();

                array_push($userIds, $userId);
            }

            return UserModel::with('department', 'location')
                ->where(function ($q) use ($request) {
                    $q->where('FirstName', 'like', '%' . $request->input('Name', '') . '%')
                        ->orWhere('LastName', 'like', '%' . $request->input('Name', '') . '%')
                        ->when($request->filled('UserStatus'), function ($q) use ($request) {
                            $q->where('UserStatus', $request->UserStatus);
                        });
                })
                ->when(
                    $request->filled('Profile'),
                    fn($q) => $q->where(fn($q) => $q->where('UserType', UserModel::TEAM_MEMBER)->orWhere('UserType', null)),
                    fn($q) => $q->where('UserType', UserModel::TEAM_MEMBER)
                )
                ->whereIn('UserID', $userIds)
                ->orderBy('CreatedAt', "desc")
                ->paginate($request->PerPage ? $request->PerPage : UserModel::PAGE_COUNT_10);
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getTeamMember::{$this->fileName}"
            );
        }
    }

    /**
     * find team member
     *
     */
    public function findTeamMember($id) {
        try {
            $company = auth('api')->user()->userClientLink;
            $userIds = [];

            if ($company->CompanyId) {
                $userIds = UserClientLinkModel::where("CompanyId", $company->CompanyId)
                    ->distinct()
                    ->pluck('UserId')
                    ->toArray();
            }

            if (in_array($id, $userIds)) {
                $departmentList = DepartmentModel::where('DepartmentStatus', DepartmentModel::ACTIVE)
                    ->where(function ($q) use ($company) {
                        $q->where('ClientId', UserRole::ADMIN)
                            ->orWhere('ClientId', $company->ClientId);
                    })
                    ->pluck('DepartmentName', 'DepartmentId')
                    ->all();

                $teamMember = UserModel::with(
                    'role',
                    'department',
                    'department.clientDepartment',
                    'location'
                )->where('UserId', $id)->first();

                //removing the apneding data
                if ($teamMember) {
                    $teamMember->setAppends([]);
                }
                $teamMember->DepartmentList = $departmentList;

                return $teamMember;
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****findTeamMember::{$this->fileName}"
            );
        }
    }

    /**
     * delete team Member
     */
    public function delete($request) {
        try {
            $user = auth('api')->user();
            $userId = $user->UserId;
            $clientId = $user->UserClientLink->ClientId;
            $techCount = $this->findTechs($request->Id);

            $isSubscriberUser = UserModel::join('UserRoleLink as url', 'url.UserId', '=', 'User.UserId')
                ->whereIn('url.RoleId', [
                    UserRole::ENDUSERSUBSCRIBER,
                    UserRole::MANUSUBSCRIBER,
                    UserRole::SUPPLIERSUBSCRIBER,
                    UserRole::SUPPORTSUBSCRIBER
                ])
                ->where('User.UserId', $request->Id)
                ->first();

            if ($techCount > 0 || $isSubscriberUser) {
                return $isSubscriberUser ? ['isSubscriberUser' => true] : null;
            }

            $email = UserModel::where('UserId', $request->Id)->pluck('Email');

            UserInviteEmailModel::where('Email', $email)->update(['Status' => UserModel::DELETED]);

            UserModel::where('UserId', $request->Id)->update(['UserStatus' => UserModel::DELETED]);

            $teamMembers = findTeamMembers(
                $clientId,
                $userId,
                ACTIVE
            );

            foreach ($teamMembers as $member) {
                ExportFiles::dispatch(
                    TEAM_MEMBER_DETAILS_SOCKET,
                    (object)$request->all(),
                    $user,
                    DELETE,
                    $member,
                    []
                );
            }

            return true;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****delete::{$this->fileName}"
            );
        }
    }

    /**
     * find techs and check if there is any active tech associated with member
     * fetch data from ItemAssigned, ItemTech
     */
    public function findTechs($userId)
    {
        try {
            $techStatusId = DB::table('LifeCycleStatus')
                ->whereIn('LifeCycleStatusName', [
                    'Inative',
                    'Deleted',
                    'Pending Inactive',
                    'Disposed'
                ])
                ->pluck('LifeCycleStatusId')
                ->toArray();

            $itemAssigned = ItemAssigned::where('UserId', $userId)
                ->pluck('ItemAssignedId')
                ->toArray();

            return ItemTech::whereIn('ItemAssignedId', $itemAssigned)
                ->whereNotIn('LifeCycleStatusId', $techStatusId)
                ->where('ItemTechStatus', ItemTech::ACTIVE)
                ->get()
                ->count();
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****findTechs::{$this->fileName}"
            );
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
                return null;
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

                if (!$req->has('isBulk') || ($req->has('isBulk') && !$req->isBulk)) {
                    foreach ($teamMembers as $member) {
                        ExportFiles::dispatch(
                            TEAM_MEMBER_DETAILS_SOCKET,
                            (object)$req->all(),
                            $currentUserDetails,
                            UPDATE,
                            $member,
                            $response
                        );
                    }

                    updateUserRedis($currentUserDetails->UserId);
                }

                DB::commit();
                return $response->EmployeeId;
            }

            DB::rollBack();
            return false;
        } catch (Exception $e) {
            throw new Exception($e->getMessage() . "****update::{$this->fileName}");
        }
    }


    //update team member
    //update employee id if chosen internal, otherwise dont update
    public function updateUserModelInfo($req, $id, $email = null) {
        try {
            $array = $req->only(
                'FirstName', 'LastName', 'Email', 'Position',
                'LocationTypeId', 'CountryIso', 'CountryCode', 'UserStatus'
            );

            $array['MobileNo'] = str_replace(
                [' ', '-'], '',
                substr($req->MobileNo, strpos($req->MobileNo, ' ') + 1,
                    strlen($req->MobileNo) - 1)
            );

            // if user chosen internal then, update employeeid
            if (!auth('api')->user()->userClientLink->userClient->EmployeeIdConfig) {
                $array['EmployeeId'] = $req->EmployeeId;
            }

            $token = Str::random(60);
            $user = UserModel::where('UserId', $id)->first();

            // Update when email already exists with deleted Status
            if ($user->UserStatus == UserModel::DELETED) {
                return $this->handleDeletedUser($req, $email, $array, $token);
            }

            if ($user) {
                return $this->handleActiveUser($req, $id, $array, $user, $token);
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****updateUserModelInfo::{$this->fileName}"
            );
        }
    }

    //update client role
    public function updateClientRole($request, $userId) {
        try {
            $userRole = UserRoleLinkModel::where('UserId', $userId)
                ->first();

            RolePermissionModel::where('UserRoleId', $userRole->UserRoleId)
                ->first();

            RolePermissionModel::where('UserRoleID', $userRole->UserRoleId)
                ->update(['UserRoleID' => $request->get('UserRoleId')]);

            if ($userRole) {
                UserRoleLinkModel::where('UserId', $userId)
                    ->update(['RoleId' => $request->get('UserRoleId')]);

                return $userRole;
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****updateClientRole::{$this->fileName}"
            );
        }
    }

    //update permission
    public function updateRolePermission($clientRole, $request) {
        try {
            return RolePermissionModel::where('UserRoleID', $clientRole->RoleId)
                ->update([
                    'Access' => $request->get('Access'),
                ]);
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****updateRolePermission::{$this->fileName}"
            );
        }
    }

    //update Department
    //fetch department using department name and clientid
    //get departmentid and update it in clientdeptlink
    public function updateDepartment($request, $userId) {
        try {
            $client = auth('api')->user()->userClientLink->userClient;

            $clientDeptLink = ClientDeptLinkModel::where([
                    'DepartmentId' => $request->DepartmentId,
                    'ClientId' => $client->ClientId
                ])
                ->first();

            return UserModel::where('UserId', $userId)
                ->update(['ClientDeptLinkId' => $clientDeptLink->ClientDeptLinkId]);
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****updateDepartment::{$this->fileName}"
            );
        }
    }

    //get team member according to location
    public function getTeamMemberLocation($request) {
        try {
            $names = explode(',', $request->Name);
            $company = auth('api')->user()->userClientLink;

            $userIds = UserClientLinkModel::with('userClient')
                ->where("CompanyId", $company->CompanyId)
                ->whereHas('userClient', fn ($q) => $q->where('RoleId', $company->userClient->RoleId))
                ->distinct()
                ->pluck('UserId')
                ->toArray();

            return UserModel::with('role', 'department', 'location')
                ->where(function ($q) use ($names) {
                    $q->orWhereHas('location', function ($q) use ($names) {
                        $q->where(function ($q) use ($names) {
                            foreach ($names as $name) {
                                $q->orWhere('LocationTypeName', 'LIKE', '%' . $name . '%');
                            }
                        });
                    });
                })
                ->where('UserType', UserModel::TEAM_MEMBER)
                ->whereIn('UserId', $userIds)
                ->orderBy('CreatedAt', "desc")
                ->paginate($request->PerPage ? $request->PerPage : UserModel::PAGE_COUNT_10);
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getTMLocation::{$this->fileName}"
            );
        }
    }

    //get team member according to Status

    public function getTeamMemberAccStatus($request) {
        try {
            $company = auth('api')->user()->userClientLink;

            $userIds = UserClientLinkModel::where("CompanyId", $company->CompanyId)
                ->distinct()
                ->pluck('UserID')
                ->toArray();

            if ($request->input('Status', '') == 'All') {
                $users = UserModel::with('role', 'department', 'location')
                    ->where('UserType', UserModel::TEAM_MEMBER)
                    ->whereIn('UserID', $userIds)
                    ->orderBy('CreatedAt', "desc")
                    ->paginate(UserModel::PAGE_COUNT_10);
            } else {
                $users = UserModel::with('role', 'department', 'location')
                    ->where(function ($q) use ($request) {
                        $q->where('UserStatus', $request->input('UserStatus'));
                    })
                    ->where('UserType', UserModel::TEAM_MEMBER)
                    ->whereIn('UserID', $userIds)
                    ->orderBy('CreatedAt', "desc")
                    ->paginate($request->PerPage ? $request->PerPage : UserModel::PAGE_COUNT_10);
            }

            return $users;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getTMAccStatus::{$this->fileName}"
            );
        }
    }

    //activiate Deactiviate Team Member
    public function activiateDeactiviateTeamMember($request) {
        try {
            $user = auth('api')->user();
            $userClientLink = $user->userClientLink;
            $clientId = $userClientLink->ClientId;
            $techCount = $this->findTechs($request->Id);

            if ($techCount > 0) {
                return null;
            }

            $userStatus = UserModel::where('UserId', $request->Id)
                ->update(['UserStatus' => $request->Status]);

            if ($userStatus) {
                $teamMembers = findTeamMembers(
                    $clientId,
                    $user->UserId,
                    ACTIVE
                );

                foreach ($teamMembers as $member) {
                    ExportFiles::dispatch(
                        TEAM_MEMBER_DETAILS_SOCKET,
                        (object)$request->all(),
                        $user,
                        ACTIVATE,
                        $member
                    );
                }
            }
            return true;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****activateDeactivateTM::{$this->fileName}"
            );
        }
    }

    public function getTeamMemberPermission($request) {
        try {
            $company = auth('api')->user()->userClientLink;
            $userIds = [];

            if ($company->CompanyId) {
                $userIds = UserClientLinkModel::where("ClientId", $company->ClientId)
                    ->distinct()
                    ->pluck('UserId')
                    ->toArray();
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
                ->get()
                ->makeHidden(['timezone', 'companytimezone', 'tzapplied']);

            $users['Members'] = $members;

            return $users;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getTeamMemberPermission::{$this->fileName}"
            );
        }
    }

    public function getTeamMemberInAscDescOrder($request, $company = null) {//NOSONAR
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
                return LocationModel::with(['user' => function ($q) use ($request, $statuses) {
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
                $result = $userData->paginate($request->PerPage ? $request->PerPage : UserModel::PAGE_COUNT_10);

                // removing the appended data from the result
                $result->getCollection()->each(function ($userData) {
                    $userData->setAppends([]);
                });

                return $result;
        } catch (Exception $e) {
            throw new Exception($e->getMessage() . "****getTMInAscDecOrder::{$this->fileName}");
        }
    }

    /**
     * fetch external assigned Users
     */
    public function assignedUsers($request) {
        try {
            $user = auth('api')->user();
            $userId = $user ? $user->UserId : $request->UserId;
            $clientId = UserClientLinkModel::where('UserId', $userId)
                ->value('ClientId');

            $itemAssigned = new ItemAssigned();

            $itemAssignedData = $itemAssigned->fetchUserId($userId)
                ->withCount('itemTech as AssetCount')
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
                ->where('ItemAssigned.ClientId', $clientId)
                ->where('UserId', null)
                ->selectRaw(
                    "CONCAT(ItemAssigned.FirstName, ' ', COALESCE(ItemAssigned.LastName, '')) as AssignedName"
                )
                ->where('ItemAssignedStatus', ACTIVE)
                ->groupBy('ItemAssigned.ItemAssignedId');

            $sortData = array_filter($request->Sort);

            // Default sorting
            if (!count($sortData)) {
                $sortData = ['ItemAssignedId' => 'desc'];
            }

            foreach ($sortData as $key => $value) {
                $itemAssignedData->orderBy($key, $value);
            }

            return $itemAssignedData->paginate(
                $request->PerPage ? $request->PerPage : ItemAssigned::PAGE_COUNT_10
            );
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****assignedUsers::{$this->fileName}"
            );
        }
    }

    public static function updateAssignedUsers ($request) { //NOSONAR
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
            if (isset($request->AssignedLastName) && isset($request->AssignedFirstName)) {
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
            if ($NameCheck && $emailCheck && $employeeIdCheck) {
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

            if (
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
            if ($isUserPresent) {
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
        } catch (Exception $e) {
            throw new Exception($e->getMessage() . "****updateAssignedUser::TeamMemberService");
        }
    }

    public function deleteAssignedUsers($request) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;

            $assignedUser = ItemAssigned::join('ItemTech', 'ItemTech.ItemAssignedId', '=', 'ItemAssigned.ItemAssignedId')
                ->where('ItemAssigned.ItemAssignedId', $request->ItemAssignedId)
                ->where('ItemAssigned.ClientId', $clientId)
                ->where('ItemAssigned.UserId', null)
                ->get();

            if ($assignedUser->isEmpty()) {
                return ItemAssigned::where('ItemAssignedId', $request->ItemAssignedId)
                    ->where('ClientId', $clientId)
                    ->update(['ItemAssignedStatus' => ItemAssigned::DELETED]);
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****deleteAssignedUsers::{$this->fileName}"
            );
        }
    }

    /**
     * validate bulk team member
     * @SuppressWarnings("php:S134")
     */
    public function validateBulk($request) //NOSONAR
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
            $locations = collect((new Location())
                        ->getAction($request, 'getLocationDropdown'))
                        ->pluck('LocationTypeName')
                        ->map(fn($v) => strtolower($v))
                        ->toArray();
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

                if(strlen($member->FirstName) > 50) {
                    array_push($validationError, __('message.should_not_be_more_than_characters', ['name' => 'First Name', 'limit' => 50]));
                }
                // mandatory last name
                if (!$member->LastName) {
                    array_push($requiredFields, 'Last Name');
                }
                if(strlen($member->LastName) > 50) {
                    array_push($validationError, __('message.should_not_be_more_than_characters', ['name' => 'Last Name', 'limit' => 50]));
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
                } elseif (!preg_match(COUNTRY_CODE_REGEX, $member->CountryCode)) {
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
                if(strlen($member->BusinessEmail) > 320) {
                    array_push($validationError, __('message.should_not_be_more_than_characters', ['name' => 'Email', 'limit' => 320]));
                }

                if (isset($member->UserId)) {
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
                if ($member->Position && strlen($member->Position) > 255) {
                    array_push(
                        $validationError,
                        __(
                            'message.length_should_not_be_more_then',
                            ['name' => 'Position', 'value' => '255']
                        )
                    );
                }

                // madatory department
                if (!$member->DepartmentName) {
                    array_push($requiredFields, 'Department');
                } elseif (!in_array(strtolower($member->DepartmentName), $departments)) {
                    array_push($invalidErr, 'Department');
                }

                // madatory member location
                if (!$member->MemberLocation) {
                    array_push($requiredFields, 'Location');
                } elseif (!in_array(strtolower($member->MemberLocation), $locations)) {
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
        } catch (Exception $e) {
            throw new Exception($e->getMessage() . "****validateBulk::{$this->fileName}");
        }
    }

    /**
     * create bulk team members
     */
    public function createBulk($request) {
        try {
            $members = [];
            $user = auth('api')->user();
            $userId = $user->UserId;
            $userClientLink = auth('api')->user()->userClientLink;
            $clientId = $userClientLink->ClientId;
            $clientRoleId = $userClientLink->userClient->clientRole->ClientRoleId;

            $userIds = UserClientLinkModel::where('ClientId', $clientId)
                ->pluck('UserId')
                ->toArray();

            foreach ($request->Members as $member) {
                if (!array_key_exists('validationErrors', $member) ||
                    (array_key_exists('validationErrors', $member) && !$member['validationErrors'])) {

                    $departmentId = $this->getDepartmentId($member, $clientId);
                    $roleId = $this->getRoleId($member, $clientRoleId);
                    $location = $this->getLocation($member, $userIds);
                    $this->mergeMemberData($request, $member, $departmentId, $roleId, $location);
                    $employeeId = (array_key_exists('UserId', $member) && $member['UserId'])
                        ? $this->update($request, $member['UserId'])
                        : $this->store($request);

                    $member['EmployeeId'] =  $employeeId;
                    $member['Upload'] = __('message.upload_success');
                } else {
                    $member['Upload'] = __('message.upload_failed');
                }

                array_push($members, $member);
            }

            $teamMembers = findTeamMembers($clientId, null, ACTIVE);
            updateUserRedis($userId);

            foreach($teamMembers as $member) {
                ExportFiles::dispatch(
                    TEAM_MEMBER_DETAILS_SOCKET,
                    (object)$request->all(),
                    $user,
                    BULK,
                    $member
                );
            }

            return $members;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****createBulk::{$this->fileName}"
            );
        }
    }

    /**
     * Resend Team member invitation link
     */
    public function resendTeamMemberInvite($request) {
        try {
            $token    = Str::random(60);
            $email    = $request->Email;
            $mailType = TEAM_MEMBER_INVITE;

            // Find previous resend-link
            $invite = UserInviteEmailModel::where([
                    'Email'    => $email,
                    'MailType' => $mailType
                ])
                ->latest('CreatedAt')
                ->first();

            if (!$invite) {
                // If not exists, then mark all tokens associated with this email as deleted
                UserInviteEmailModel::where(['Email' => $email])
                    ->update(['Status' => UserInviteEmailModel::DELETED]);
            } else {
                // If exists, then mark previous token associated with this email as deleted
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
            getHelperFunctions()->logEmailSent('resendTeamMemberInvite', $data->Email, null);

            return true;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****resendTeamMemberInvite::{$this->fileName}"
            );
        }
    }

    /**
     * validate assigned users information
     */
    public static function validateBulkAssignedUsers($request) { //NOSONAR
        try {
            $res = [];
            $upload = true;
            $assignedUsersArray = [];
            $firstNameArray = [];
            $lastNameArray = [];
            $emailArray = [];
            $employeeIdArray = [];
            $clientId = auth('api')->user()->userClientLink->ClientId;
            foreach ($request->AssignedUsers as $data) {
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
                if(strlen($data->FirstName) > 50) {
                    array_push($err, __('message.should_not_be_more_than_characters', ['name' => 'First Name', 'limit' => 50]));
                }

                $isNameExist = false;
                if (!$data->LastName) {
                    array_push($requiredFields, 'Last Name');
                }
                if(strlen($data->LastName) > 50) {
                    array_push($err, __('message.should_not_be_more_than_characters', ['name' => 'Last Name', 'limit' => 50]));
                }

                if ($data->FirstName && $data->LastName) {
                    //check assigned user if it is already exists in the db
                    $nameCheck = ItemAssigned::where('ClientId', $clientId)
                    ->where('LastName', $data->LastName)
                    ->where('FirstName', $data->FirstName)
                    ->when(
                        isset($data->ItemAssignedId),
                        fn($q) => $q->where('ItemAssignedId', '<>', $data->ItemAssignedId)
                    )->where('ItemAssignedStatus', '<>', ItemAssigned::DELETED)
                    ->when(
                        isset($data->ItemAssignedId),
                            fn($q) => $q->where('ItemAssignedId', '<>', $data->ItemAssignedId)
                    )->exists();

                    // Check if Full name already exists in the grid itself
                    if (
                        $nameCheck ||
                        (
                            in_array($data->FirstName, $firstNameArray) &&
                            in_array($data->LastName, $lastNameArray)
                        )
                    ) {
                        $isNameExist = true;
                    } else {
                        array_push($firstNameArray, $data->FirstName);
                        array_push($lastNameArray, $data->LastName);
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
                    )->where('ClientId', $clientId)
                    ->where('ItemAssignedStatus', '<>', ItemAssigned::DELETED)
                    ->when(
                        isset($data->ItemAssignedId),
                        fn($q) => $q->where('ItemAssignedId', '<>', $data->ItemAssignedId)
                    )->exists();
                    // Check if email already exists in the grid itself

                    if ($emailCheck || (in_array($data->AssignedEmail, $emailArray))) {
                        $isEmailExist = true;
                    } else {
                        array_push($emailArray, $data->AssignedEmail);
                    }
                }
                if(strlen($data->AssignedEmail) > 320) {
                    array_push($err, __('message.should_not_be_more_than_characters', ['name' => 'Email', 'limit' => 320]));
                }
                $isEmployeeIdExist = false;
                if (!$data->AssignedEmployeeId) {
                    array_push($requiredWarnings, 'Employee Id');
                } else {
                    $employeeIdCheck = ItemAssigned::where(
                            'AssignedEmployeeId',
                            $data->AssignedEmployeeId
                    )->where('ClientId', $clientId)
                    ->where('ItemAssignedStatus', '<>', ItemAssigned::DELETED)
                    ->when(
                        isset($data->ItemAssignedId),
                        fn($q) => $q->where('ItemAssignedId', '<>', $data->ItemAssignedId)
                    )->exists();

                    // Check if employeeId already exists in the grid itself
                    if ($employeeIdCheck || (in_array($data->AssignedEmployeeId, $employeeIdArray))) {
                        $isEmployeeIdExist = true;
                    } else {
                        array_push($employeeIdArray, $data->AssignedEmployeeId);
                    }
                }

                if ($isNameExist && $isEmailExist && $isEmployeeIdExist) {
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
        } catch (Exception $e) {
            throw new Exception($e->getMessage() . "****validateBulkUsers::TeamMemberService");
        }
    }

     /**
     * insert assigned users bulk import data
     */
    public static function insertBulkAssignedUsers($request) {
        try {
            $res = [];
            $userDetails = auth('api')->user();
            $clientId = $userDetails->userClientLink->ClientId;

            foreach ($request->AssignedUsers['data'] as $data) {
                if (!$data['ValidationErrors']) {
                    $req = new Request;
                    $req->merge($data);
                    $req->merge(['AssignedFirstName' => $data['FirstName']]);
                    $req->merge(['AssignedLastName' => $data['LastName']]);

                    $updateRes = (object) self::updateAssignedUsers($req);

                    if (is_a($updateRes, 'App\Models\Technology\ItemAssigned')) {
                        $data = (object)$data;
                        $data->Upload = __('message.upload_success');
                    } else {
                        $data = (object)$data;
                        $data->Upload = __('message.upload_failed');
                    }
                } else {
                    $data = (object)$data;
                    $data->Upload = __('message.upload_failed');
                }

                array_push($res, $data);
            }

            $users = findTeamMembers($clientId, null, ACTIVE);

            foreach ($users as $user) {
                ExportFiles::dispatch(
                    ASSIGNED_USERS,
                    [],
                    $userDetails,
                    BULK,
                    $user
                );
            }

            return $res;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****insertBulkUsers::TeamMemberService"
            );
        }
    }

    /**
     * Retrieve the listing of asset history for a particular team member or assigned user.
     */
    public static function getAssetHistory($request) {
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
                ? ItemAssigned::where('UserId', $request->userId)
                    ->value('ItemAssignedId')
                : $request->itemAssignedId;

            // Fetch corresponding data with ItemAssignedId
            // using default value as there be data with null value in database
            return ItemTechLog::where('ItemTechLog.OldEntityId', $itemAssignedId ?? '$$')
                ->join('ItemTech as it', 'it.ItemTechId', '=', 'ItemTechLog.ItemTechId')
                ->join('TechGroup as tg', 'tg.TechGroupId', '=', 'it.TechGroupId')
                ->join('v_BrandProductMaster as v_bpm', 'v_bpm.BrandProductId', '=', 'it.BrandProductId')
                ->when(isset($request->SearchInput) && $request->SearchInput !== '', function ($q) use ($request) {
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
                ->paginate(
                    $request->PerPage ? $request->PerPage : ItemTech::PAGE_COUNT_10
                );
        } catch (Exception $e) {
            throw new Exception($e->getMessage() . "****getAssetHistory::TeamMemberService");
        }
    }

    public function getlocations($request) {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;

            return DB::table('UserClientLink as ucl')
                ->join('User as u', 'ucl.userId', '=', 'u.userId')
                ->join('LocationType as lt', 'u.LocationTypeId', '=', 'lt.LocationTypeId')
                ->where('ucl.ClientId', $clientId)
                ->where('u.UserStatus', '<>', 'Deleted')
                ->select('lt.LocationTypeId', 'lt.LocationTypeName')
                ->groupByRaw("1,2")
                ->orderBy('lt.LocationTypeName', "asc")
                ->paginate(
                    $request->PerPage ? $request->PerPage : UserModel::PAGE_COUNT_10
                );
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getLocation::{$this->fileName}"
            );
        }
    }
}
