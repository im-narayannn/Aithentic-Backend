<?php

namespace App\Rules;

use App\Models\Partner\PartnerDomain;
use Illuminate\Contracts\Validation\Rule;

class ValidateContactEmail implements Rule
{
    /**
     * @var array
     */
    protected $urls = [];

    /**
     * @var int
     */
    protected $partnerId;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($urls, $partnerId)
    {
        $this->urls = $urls;
        $this->partnerId = $partnerId;
    }

    /**
     * Determine if contact email matches any in the list of domains.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        $passes = false;
        foreach($this->urls as $url) {
            $checkIdOrUrl = PartnerDomain::join('CompanyDomain as cc', 'cc.CompanyDomainId', '=', 'PartnerDomain.CompanyDomainId')->where(['PartnerId' => $this->partnerId, 'cc.CompanyDomainId' => $url])
                                            ->where('Status', '<>', 'Deleted')->first();
            $url = $checkIdOrUrl ? $checkIdOrUrl->CompanyDomainName : $url;
            if(str_ends_with($value, $url)){
                $passes = true;
                break;
            }
        }
        return $passes;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.invalid_domain_email_combination');
    }
}
