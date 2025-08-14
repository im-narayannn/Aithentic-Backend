<?php

namespace App\Rules;

use App\Models\Clients\Client;
use App\Models\Company\Company;
use App\Models\Company\CompanyClientLink;
use Illuminate\Contracts\Validation\Rule;

class CompanyName implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($roleId)
    {
        $this->roleId = $roleId;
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
        $company = Company::where('CompanyName', $value)->first();
        if ($company) {
            $clientIds = CompanyClientLink::where('CompanyId', $company->CompanyId)->pluck('ClientId')->toArray();
            $clientExists = Client::whereIn('ClientId', $clientIds)->where('RoleId', $this->roleId)->first();
            return $clientExists ? false : true;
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
        return __('message.company_with_same_role_exists');
    }
}
