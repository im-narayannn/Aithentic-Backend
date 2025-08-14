<?php

namespace App\Services\Traits\v8;
use App\Models\{
    User\User as UserModel,
    User\UserInviteEmail as UserInviteEmailModel,
    Department as DepartmentModel,
    LocationType,
};
use Carbon\Carbon;
use App\Models\User\UserRole;
use Illuminate\Support\Facades\DB;
use App\Jobs\v8\InviteTeamMember;
use Exception;
use App\Models\Clients\Client;
use App\Events\v8\ExportFiles;
use App\Models\Technology\ItemAssigned;

/** This is Used to ignore the throw Generic exception sonar error
* @SuppressWarnings("php:S112")
*/
trait TeamMemberTrait {

    /**
     * The below mentioned functions belongs to Store function (main function)
     * [
     * extractItemAssignedId, removeIdFromRequest
     * getClient, createOrUpdateUserInvite, getTeamMembers,
     * notifyTeamMembers, handleAssigneeConversion,
     * getUserStoreResponse
     * ]
     */
    private function extractItemAssignedId(&$req) {
        try {
            if (isset($req->Id) && $req->Id) {
                $itemAssignedId = $req->Id;
                $req = $this->removeIdFromRequest($req);
                return $itemAssignedId;
            }
            return null;
        }  catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****extractItemAssignedId::{$this->fileName}"
            );
        }
    }

    private function removeIdFromRequest($req) {
        try {
            foreach ($req->all() as $key => $values) {
                if ($key == 'Id') {
                    unset($req[$key]);
                    break;
                }
            }
            return $req;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****removeIdFromRequest::{$this->fileName}"
            );
        }
    }

    private function getClient($req) {
        try {
            //added this condition as now as partner is sending registering request for non loggedin user
            if (isset($req->PartnerContactInvite) && $req->PartnerContactInvite) {
                return Client::where('ClientId', $req->ClientId)->first();
            } else {
                return auth('api')->user()->userClientlink->userClient;
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getClient::{$this->fileName}"
            );
        }
    }

    private function createOrUpdateUserInvite($req, $token) {
        try {
            return UserInviteEmailModel::updateOrInsert(
                ['Email' => $req->Email],
                [
                    'Token' => $token,
                    'CreatedAt' => Carbon::now('UTC'),
                    'UserType' => UserInviteEmailModel::TeamMember,
                    'CompanyRoleId' => '1',
                    'MailType' => TEAM_MEMBER_INVITE,
                    'Status' => 'Active'
                ]
            );
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****createOrUpdateUserInvite::{$this->fileName}"
            );
        }
    }

    private function getTeamMembers($req, $client) {
        try {
            // send new added team member to all other team members except loggedin user
            if (isset($req->PartnerContactInvite) && $req->PartnerContactInvite) {
                return findTeamMembers($client->ClientId, null, ACTIVE);
            } else {
                return findTeamMembers($client->ClientId, auth('api')->user()->UserId, ACTIVE);
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getTeamMembers::{$this->fileName}"
            );
        }
    }

    private function sendTeamMemberNotifications($req, $teamMembers, $user) {
        try {
            if (!$req->has('isBulk') || ($req->has('isBulk') && !$req->isBulk)) {
                $partnerUser = isset($req->PartnerContactInvite) && $req->PartnerContactInvite
                    ? UserModel::find($user->UserId)
                    : auth('api')->user();

                foreach ($teamMembers as $member) {
                    ExportFiles::dispatch(
                        TEAM_MEMBER_DETAILS_SOCKET,
                        (object) $req->all(),
                        $partnerUser,
                        CREATE,
                        $member,
                        $user
                    );
                }
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****sendTeamMemberNotifications::{$this->fileName}"
            );
        }
    }

    /** Verify if the request involves converting an assignee to a team member.
     * If the "Id" key is present in the request during the creation of the team member,
     * it indicates a request to convert an assignee into a new team member.
     */
    private function handleAssigneeConversion($req, $itemAssignedId, $user) {
        try {
            if (isset($req->Type) && $req->Type == "Convert") {
                ItemAssigned::where("ItemAssignedId", $itemAssignedId)
                    ->update([
                        "FirstName" => null,
                        "LastName" => null,
                        "AssignedEmail" => null,
                        "AssignedEmployeeId" => null,
                        "UserId" => $user->UserId
                    ]);
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****handleAssigneeConversion::{$this->fileName}"
            );
        }
    }

    private function getUserStoreResponse($req, $employeeId, $user) {
        try {
            // partner contact invite to be executed from message unregistered contact
            if (isset($req->PartnerContactInvite) && $req->PartnerContactInvite) {
                return $user->UserId;
            } else {
                return isset($employeeId) ? $employeeId : $req->EmployeeId;
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getUserStoreResponse::{$this->fileName}"
            );
        }
    }

    /**
     *  ! this three functions [handleDeletedUser,handleActiveUser,handleInvitedUser]
     *  ! are belongs to the updateUserModelInfo fucntion (main function)
     */
    private function handleDeletedUser($req, $email, $array, $token) {
        try {
            UserInviteEmailModel::create([
                'Email' => $req->Email,
                'CompanyRoleId' => UserInviteEmailModel::DEFAULT_COMPANY_ROLE,
                'Token' => $token
            ]);

            return UserModel::updateOrCreate(
                ['Email' => $email],
                $array
            );
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****handleDeletedUser::{$this->fileName}"
            );
        }
    }

    private function handleActiveUser($req, $id, $array, $user, $token) {
        try {
            if ($user->UserStatus == UserModel::INVITED) {
                return $this->handleInvitedUser($req, $id, $user, $array, $token);
            } elseif (
                $user->UserStatus != UserModel::INVITED &&
                $user->Email !== $req->Email
            ) {
                DB::rollBack();
                throw new \Exception(__('message.active_member_email_cannot_edit'));
            } else {
                $user->update($array);
                return DB::table('User')
                    ->where('UserId', $id)
                    ->first();
            }
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****handleActiveUser::{$this->fileName}"
            );
        }
    }

    private function handleInvitedUser($req, $id, $user, $array, $token) {
        try {
            if ($user->Email !== $req->Email) {
                $update = UserInviteEmailModel::where(['Email' => $user->Email])
                    ->update(['Status' => UserInviteEmailModel::DELETED]);

                UserInviteEmailModel::create([
                    'Email' => $req->Email,
                    'CompanyRoleId' => UserInviteEmailModel::DEFAULT_COMPANY_ROLE,
                    'Token' => $token
                ]);

                if ($update) {
                    InviteTeamMember::dispatch($req->Email, $token);
                    getHelperFunctions()->logEmailSent('handleInvitedUser', $req->Email, null);
                }
            }

            $user->update($array);
            return DB::table('User')
                ->where('UserId', $id)
                ->first();
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****handleInvitedUser::{$this->fileName}"
            );
        }
    }

    private function getDepartmentId($member, $clientId) {
        try {
            return DepartmentModel::where('DepartmentName', $member['DepartmentName'])
            ->whereIn('ClientId', [$clientId, UserRole::ADMIN])
            ->first()->DepartmentId;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getDepartmentId::{$this->fileName}"
            );
        }

    }

    private function getRoleId($member, $clientRoleId) {
        try {
            return UserRole::where('UserRoleName', $member['MemberRole'])
            ->where('ClientRoleId', $clientRoleId)
            ->first()->UserRoleId;
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getRoleId::{$this->fileName}"
            );
        }
    }

    private function getLocation($member, $userIds) {
        try {
            return LocationType::join('AddressBook as ab', 'ab.LocationTypeId', '=', 'LocationType.LocationTypeId')
            ->where(['LocationTypeName' => $member['MemberLocation']])
            ->whereIn('UserId', $userIds)
                ->first();
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****getLocation::{$this->fileName}"
            );
        }
    }

    private function mergeMemberData(&$request, $member, $departmentId, $roleId, $location) {
        try {
            $request->merge(array_merge(
                $member,
                [
                    'LocationTypeId' => $location->LocationTypeId,
                    'DepartmentId' => $departmentId,
                    'UserRoleId' => $roleId,
                    'CountryIso' => $member['CountryIso'],
                    'Email' => (array_key_exists('UserId', $member) && $member['UserId']) ? $member['Email'] : $member['BusinessEmail'],
                    'MobileNo' => ' ' . $member['MobileNo'],
                    'isBulk' => true
                ]
            ));
        } catch (Exception $e) {
            throw new Exception(
                $e->getMessage() . "****mergeMemberData::{$this->fileName}"
            );
        }
    }
}
