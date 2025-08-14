<?php

namespace App\Rules;

use App\Models\Company\Company;
use App\Models\User\User;
use Illuminate\Contracts\Validation\Rule;

class CheckEmailExists implements Rule
{
    protected $roleId;
    protected $companyName;
    protected $userId;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($company, $role, $userId)
    {
        $this->roleId = $role;
        $this->companyName = $company;
        $this->userId = $userId;
    }

    /**
     * Logic to check if email already exists
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        $company = Company::where('CompanyName', $this->companyName)->first();

        $emails = User::selectRaw('User.Email')
            ->join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
            ->join('Client as c', 'ucl.ClientId', '=', 'c.ClientId')
            ->join('CompanyClientLink as ccl', 'ccl.ClientId', '=', 'ucl.ClientId')
            ->where('ccl.CompanyId', '<>', $company ? $company->CompanyId : null)
            ->where('User.UserId', '<>', $this->userId)
            ->orWhere(function ($q) use ($company) {
                $q->where('ccl.CompanyId', $company ? $company->CompanyId : null)
                    ->where('c.RoleId', $this->roleId)
                    ->whereNotIn('User.UserStatus', [
                        User::INVITED,
                        User::ACTIVE,
                        User::INACTIVE,
                        User::DELETED
                    ]);
            })
            ->distinct()
            ->pluck('Email')
            ->toArray();

        return !in_array($value, $emails);
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.already_exists', ['name' => 'Email']);
    }
}
