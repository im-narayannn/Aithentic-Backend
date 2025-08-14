<?php

namespace App\Rules;

use App\Models\Department;
use App\Models\User\UserRole;
use Illuminate\Contracts\Validation\Rule;

class DepartmentList implements Rule
{
    protected $departmentId;
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($departmentId)
    {
        $this->departmentId = $departmentId;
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
        $departmentId = $this->departmentId;
        $clientId = auth('api')->user()->userClientLink->ClientId;
        //get department id created by members
		//check if it contains the department name
        return !(Department::where('DepartmentName', $value)
                            ->where('DeletedAt', NULL)
                            ->when(!is_null($departmentId), 
                                    fn($q) => $q->where('DepartmentId', '<>', $departmentId)
                                                ->where('ClientId', $clientId))
						->first());
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.department_already_exists');
    }
}
