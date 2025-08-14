<?php

namespace App\Rules;

use App\Models\Company\Company;
use App\Models\Company\CompanyContact;
use App\Models\Company\CompanyDomain;
use Illuminate\Contracts\Validation\Rule;

class BusinessUrl implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($companyId, $contacts, $companyName)
    {
        $this->companyId = $companyId;
        $this->contacts = $contacts;
        $this->companyName = $companyName;
    }

    /**
     * Check if domain entered already exists.
     *
     * @param  string  $attribute
     * @param  mixed  $domain
     * @return bool
     */
    public function passes($attribute, $domain)
    {
        $domain = array_filter($domain, fn ($q) => $q !== null);
        if($this->companyId){
            $checkDomainWithOtherCompany = domainExists($this->companyId, $domain);
        }
        else {
            $this->company = Company::where('CompanyName', $this->companyName)->first();
            if ($this->company)
                $this->companyId = $this->company->CompanyId;
            $checkDomainWithOtherCompany = domainExists($this->companyId, $domain);

        }
        if ($checkDomainWithOtherCompany) {
            $companyName = Company::where('CompanyId' , $checkDomainWithOtherCompany->CompanyId)->first();
            $this->message = __('message.domain_already_taken', ['domain' => $checkDomainWithOtherCompany->CompanyDomainName , 'companyName' => $companyName->CompanyName]);
            return false;
        }

        $domains = CompanyDomain::whereIn('CompanyDomainId', $domain)->pluck('CompanyDomainName', 'CompanyDomainId')->toArray();
        $domains = array_merge($domains, array_diff($domain, array_keys($domains)));
        $domainMatched = false;
        foreach ($domains as $domain) {
            $domainName = $domain;
            if (count(array_filter($domains, fn ($el) => trimDomain([strtolower($el)])[0] == trimDomain([strtolower($domain)])[0])) > 1) {
                $this->message = __('message.domain_already_taken', ['domain' => $domain]);
                return false;
            }

            foreach ($this->contacts as $contact) {
                if ($contact['CompanyContactId']) {
                    $contactEmail = CompanyContact::find($contact['CompanyContactId'])->ContactEmail;
                    if (str_ends_with(strtolower($contactEmail), trimDomain([strtolower($domain)])[0])) {
                        $domainMatched = true;
                    }
                } else {
                    if (str_ends_with(strtolower($contact['ContactEmail']), strtolower(trimDomain([$domain])[0]))) {
                        $domainMatched = true;
                    }
                }
            }
        }

        if (count($this->contacts) && !$domainMatched) {
            $this->message = __('message.domain_does_not_match', ['name' => $domainName]);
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
        return $this->message;
    }
}
