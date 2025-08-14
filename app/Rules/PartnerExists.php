<?php

namespace App\Rules;

use App\Models\Partner\Partner;
use Illuminate\Contracts\Validation\Rule;

class PartnerExists implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($companyId, $action)
    {
        $this->action = $action;
        $this->companyId = $companyId;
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
        $clientId = auth('api')->user()->userClientLink->ClientId;
        $partner = Partner::where([
            'RoleId' => $value,
            'ClientId' => $clientId,
            'CompanyId' => $this->companyId,
            'Status' => Partner::ACTIVE
        ])->first();
        if($partner && $this->action == 'Add')
            return false;
        return true;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.partner_already_exists');
    }
}
