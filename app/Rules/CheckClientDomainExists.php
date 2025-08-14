<?php

namespace App\Rules;

use App\Models\Company\CompanyDomain;
use Illuminate\Contracts\Validation\Rule;

class CheckClientDomainExists implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct(string $domain)
    {
        $this->domainValue = $domain;
        $this->domains = CompanyDomain::pluck('CompanyDomainName')->toArray();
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
        $value = strpos($value, '@') == false ? $value : substr($value, strpos($value, '@') + 1);
        if (in_array(trimDomain([$value])[0], $this->domains)) return false;
        return true;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'Domain name ' . __('message.already_exists', ['name' => $this->domainValue]);
    }
}
