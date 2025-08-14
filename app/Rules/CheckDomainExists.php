<?php

namespace App\Rules;

use App\Models\{
    User\UserClientLink
};
use App\Models\Company\Company;
use App\Models\Company\CompanyClientLink;
use App\Models\Company\CompanyDomain;
use App\Models\User\User;
use Illuminate\Contracts\Validation\Rule;

class CheckDomainExists implements Rule
{
    /**
     * @var string
     */
    protected $domain;

    /**
     * @var object
     */
    protected $company;

    /**
     * @var string
     */
    protected $companyName;

    /**
     * @var string
     */
    protected $domainValue;

    /**
     * @var array
     */
    protected $domains;

    /**
     * @var bool
     */
    protected $error = false;

    public function __construct(string $companyName, string $type = null, string $userId = null)
    {
        $this->companyName = $companyName;
        $this->company = Company::where('CompanyName', $this->companyName)->first();
        if(!$this->company) {
            $user = User::find($userId);
            if($type == 'Update' && $user && $user->UserStatus == User::INVITED) {
                $clientId = UserClientLink::where('UserId', $user->UserId)->first()->ClientId;
                $this->company = CompanyClientLink::where('ClientId', $clientId)->first();
            }
        }
        $this->domains = CompanyDomain::when($this->company, fn($q) => $q->where('CompanyId', '<>', $this->company->CompanyId))->pluck('CompanyDomainName')->toArray();
        $this->type = $type;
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
        if(gettype($value) == 'string') {
            $this->domainValue = strpos($value, '@') == false ? $value : substr($value, strpos($value, '@')+1);
            if(in_array(trimDomain([$this->domainValue])[0], $this->domains)) return false;
            return true;
        } else if(gettype($value) == 'array') {
            foreach($value as $val) {
                $this->domainValue = strpos($val, '@') == false ? $val : substr($val, strpos($val, '@')+1);
                $myDomains = CompanyDomain::where('CompanyId', $this->company->CompanyId)->pluck('CompanyDomainName')->toArray();
                if(in_array(trimDomain([$this->domainValue])[0], $this->domains) || in_array(trimDomain([$this->domainValue])[0], $myDomains)) {
                    $this->error = true;
                    return false;
                }
            }

            if($this->error) return false;
            return true;
        }
    }

    // private function checkDomainAlreadyCreated() {
    //     //condition if same company registering with diff role
    //     if($this->company && $this->type != 'Update') {
            
    //         $domains = CompanyDomain::where('CompanyId', $this->company->CompanyId)->pluck('CompanyDomainName')->toArray();
    //         if(in_array($this->domainValue, $domains)) return false;
    //     }

    //     //$domains = str_replace(['www.', 'http://', 'https://', 'https://www.', 'http://www.'], '', $this->domains);

    //     //if(in_array(str_replace(['www.', 'http://', 'https://', 'https://www.', 'http://www.'], '', $this->domainValue), $domains)) return false;
    //     return true;
    // }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.already_exists', ['name' => $this->domainValue]);
    }
}
