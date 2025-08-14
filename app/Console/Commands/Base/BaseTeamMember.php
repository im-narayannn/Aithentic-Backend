<?php

namespace App\Console\Commands\Base;

use App\Models\ClientDeptLink;
use App\Models\Department;
use App\Services\v8\TeamMember;
use Illuminate\Support\Facades\Log;

/** php:S112 is Used to ignore the throw Generic exception sonar error
* @SuppressWarnings("php:S112")
*/
class BaseTeamMember
{
    /**
     * @var object
     */
    public $user;

    /**
     * const
     */
    const ALL = 1000;

    /**
     * @var array
     */
    public $response = [];
    public $teamMember;
    /**
     * @return void
     */
    public function __construct() {
        $this->teamMember = new TeamMember();
    }

    public function parse($request, $user) {
        try {
            $company = $user->userClientLink;
            $request->UserId = $user->UserId;
            $teamMemberList = $this->teamMember->getTeamMemberInAscDescOrder($request, $company);
            return $this->transformation($teamMemberList);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function transformation($users) {
        try {
            // transforming users
            foreach ($users as $m) {
                $clientdepartment = ClientDeptLink::find($m->ClientDeptLinkId);
                $department = Department::find($clientdepartment->DepartmentId);
                $members['firstname'] = $m->FirstName;
                $members['lastname'] = $m->LastName;
                $members['assestcount'] = $m->AssetCount ?? '-';
                $members['department'] = $department->DepartmentName ?? '-';
                $members['position'] = $m->Position ?? '-';
                $members['status'] = $m->UserStatus ?? '-';
                $members['business email'] = $m->Email ?? '-';
                $members['mobile number'] = $m->MobileNo ?? '-';
                $members['location'] = $m->location->LocationTypeName ?? '-';
                $members['role'] = $m->role->userRole->UserRoleName;
                $members['premission'] = ($m->role->RoleId != 3) ? 'Read/Write' : 'Read';
                array_push($this->response, $members);
            }
            return $this->response;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function fetchAssignedUsersListing($request) {
        try {
            $assignedUser = $this->teamMember->assignedUsers($request);
            foreach ($assignedUser as $val) {
                $members['Assignee Name'] = ($val->FirstName ? ucfirst($val->FirstName) : '') . " " . $val->LastName;
                $members['Email Id'] = $val->AssignedEmail;
                $members['Employee Id'] = $val->AssignedEmployeeId;
                $members['Assigned Assets'] = $val->AssetCount ?? '-';
                array_push($this->response, $members);
            }
            return $this->response;
        } catch (\Exception $e) {
            Log::error("Error Assigned User Export:- " . $e->getMessage());
        }
    }

    public function fetchAssetHistoryListing($request) {
        try {
            $assetHistory = $this->teamMember->getAssetHistory($request);
            foreach ($assetHistory as $val) {
                $data['Asset Id'] = $val->AssetId;
                $data['GroupName'] = $val->GroupName;
                $data['BrandName'] = $val->BrandName;
                $data['Product'] = $val->ProductId;
                $data['Product Description'] = $val->ProductDescription;
                $data['Assigned Date'] = $val->LogCreatedAt->toDateString();
                array_push($this->response, $data);
            }
            return $this->response;
        } catch (\Exception $e) {
            Log::error("Error Asset History Export:- " . $e->getMessage());
        }
    }
}
