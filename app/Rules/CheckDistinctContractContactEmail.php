<?php

namespace App\Rules;

use App\Models\Company\CompanyContact;
use Illuminate\Contracts\Validation\Rule;

class CheckDistinctContractContactEmail implements Rule
{
    protected $contactId;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($inviteId)
    {
        $this->contactId = $inviteId;
    }

    /**
     * Determine if CompanyContactId selected as primary Id and rest CC Contacts have same Email Id.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        if($this->contactId) {
            $contactEmail = CompanyContact::find($this->contactId)->ContactEmail;
            if($contactEmail == $value) return false;
            return true;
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
        return 'You have already used this email';
    }
}
