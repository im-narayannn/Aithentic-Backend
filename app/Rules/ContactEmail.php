<?php

namespace App\Rules;

use App\Models\Company\CompanyContact;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\DB;

class ContactEmail implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($companyId, $companyDomainName)
    {
        $this->CompanyId = $companyId;
        $this->CompanyDomainName = $companyDomainName;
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
        $domains = [];

        //if user selects companyid from dropdown
        if($this->CompanyId) {
            $domains = DB::table('v_CompanyDomain')->select('CompanyDomainName')
                    ->where('CompanyId', $this->CompanyId)
                    ->get()->pluck('CompanyDomainName')->toArray();
        }

        // if user enters Domain Name
        if($this->CompanyDomainName) {
            $domainsList = [];
            foreach($this->CompanyDomainName as $domain) {
                $domainExists = DB::table('v_CompanyDomain')->where('CompanyDomainId', $domain)->first();
                if($domainExists) {
                    array_push($domainsList, $domainExists->CompanyDomainName);
                } else {
                    array_push($domainsList, $domain);
                }
            }
            array_push($domains, ...$domainsList);
        }

        // if user enters new companyname and selects companydomainid from dropdwn(not possible), will result in count = 0
        if(count($domains)) {
            if(strpos($attribute, 'CompanyContactId')) {
                $value = CompanyContact::find($value)->ContactEmail;
            }
            $emailDomain = substr($value, strpos($value, '@')+1);
            return in_array(strtolower($emailDomain), array_map("strtolower", $domains));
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
        return __('message.invalid_domain_email_combination');
    }
}
