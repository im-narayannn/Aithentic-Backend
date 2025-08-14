<?php

namespace App\Rules;

use App\Models\Department;
use App\Models\Technology\ItemTech;
use App\Models\User\User;
use App\Models\User\UserRole;
use Illuminate\Contracts\Validation\Rule;

class CheckDepartmentUsed implements Rule
{
    /**
     * @var int
     */
    protected $departmentId;

    /**
     * @var int
     */
    protected $status;

    /**
     * @var int
     */
    protected $clientId;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($departmentId, $status, $clientId)
    {
        $this->departmentId = $departmentId;
        $this->status = $status;
        $this->clientId = $clientId;
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        $department = Department::join('ClientDeptLink as cdl', 'cdl.DepartmentId', '=', 'Department.DepartmentId')
            ->where('Department.DepartmentId', $this->departmentId)
            ->where('cdl.ClientId', $this->clientId)
            ->select('ClientDeptLinkId', 'Department.ClientId', 'DepartmentStatus', 'DepartmentName')
            ->first();
        $user = User::where('ClientDeptLinkId', $department->ClientDeptLinkId)->get();
        $tech = ItemTech::where(['DepartmentId' => $this->departmentId, 'ClientId' => $department->ClientId])->get();
        if ($this->status === 0 && (count($user) || count($tech))) {
            return false;
        }
        return true;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.cannot_edit', ['name' => 'Department']);
    }
}
