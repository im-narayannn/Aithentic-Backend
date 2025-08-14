<?php

namespace App\Rules;

use App\Models\Company\CompanyDomain;
use App\Models\Partner\PartnerDomain;
use App\Models\Technology\ItemTech;
use App\Models\User\User;
use Illuminate\Contracts\Validation\Rule;

class CheckDomainUsed implements Rule
{
    /**
     * @var string
     */
    protected $companyDomainId;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($companyDomainId)
    {
        $this->companyDomainId = $companyDomainId;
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
        //$trimDomain = str_replace(['http://', 'https://', 'www.', 'http://www.', 'https://www.'], '', $value);
		$userExists = User::where('Email', 'like', "%{$value}")->where('UserStatus', '<>', 'Deleted')->first();
        $partnerDomain = PartnerDomain::where('CompanyDomainId', $this->companyDomainId)->where('Status', '<>', ItemTech::DELETED)->first();
        return !($userExists || $partnerDomain);
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.cannot_edit_delete', ['name' => 'Domain']);
    }
}
