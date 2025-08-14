<?php

namespace App\Rules;

use App\Models\User\{
    User,
    UserClientLink
};
use Illuminate\Contracts\Validation\Rule;

class EmployeeId implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($userId)
    {
        $this->userId = $userId;
    }

    /**
     * Determine if the employeeid exists in any team member
     * if yes return false else true
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        $clientId = auth('api')->user()->userClientLink->ClientId; //get current user clientid
        $userIds = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->all(); // get all users associated with that clientid
        // ignore user in case of update and get employeeid of clients
        $employeeIds = User::whereIn('UserId', $userIds)->where('UserId', '<>', $this->userId)->pluck('EmployeeId')->all();

        $deletedUser = User::where('EmployeeId', $value)->where('UserStatus', 'Deleted')->get();
        if ($deletedUser) {
            //when status deleted of same employee id then update that
            return true;
        } else if (in_array($value, $employeeIds)) { // if exsits then fails
            return false;
        }
        return true; //else passes
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.employeeid_already_exists');
    }
}
