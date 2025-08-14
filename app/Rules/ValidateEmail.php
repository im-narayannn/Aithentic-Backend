<?php

namespace App\Rules;

use App\Models\Company\CompanyDomain;
use Illuminate\Contracts\Validation\Rule;
use stdClass;

class ValidateEmail implements Rule
{
    protected $msg;
    protected $domain;
    protected $onlyDomain;
    protected $isDomainCheckIgnored;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct(bool $onlyDomain = null, bool $isDomainCheckIgnored = false)
    {
        $this->onlyDomain = $onlyDomain;
        $this->isDomainCheckIgnored = $isDomainCheckIgnored;
    }

    /**
     * Check if email ends with blacklisted domain.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        if (gettype($value) != 'array') {
            $this->domain = substr($value, strpos($value, '@') + 1);
            $data = checkDomainBlacklisted($this->domain, $value);
            if (!$data[0]) {
                $this->msg = $data[1];
            }
            return $data[0];
        } else {
            if (!$this->onlyDomain) {
                foreach ($value as $email) {
                    $this->domain = substr($email, strpos($email, '@') + 1);
                    $data = checkDomainBlacklisted($this->domain, $email);
                    if (!$data[0]) {
                        $this->msg = $data[1];
                        break;
                    }
                }
            } else {
                foreach ($value as $domainValue) {
                    $match = false;
                    $prefixesToRemove = ['www.', 'http://', 'https://', 'https://www.', 'http://www.']; //NOSONAR
                    $this->domain = strpos($domainValue, '@') == false
                        ? $domainValue
                        : substr($domainValue, strpos($domainValue, '@') + 1);
                    $domain = CompanyDomain::find(str_replace($prefixesToRemove, '', $this->domain));
                    if ($domain) {
                        $domainValue = $domain->CompanyDomainName;
                    }
                    if ($this->domain) {
                        if ($this->isDomainCheckIgnored && !is_numeric($this->domain)) {
                            updateBlockedUnblockedDomain(str_replace($prefixesToRemove, '', $this->domain));
                        } else {
                            foreach (getSuffix()->suffix as $suffix) {
                                if (str_ends_with($domainValue, $suffix)) {
                                    $match = true;
                                }
                            }
                            if (in_array(str_replace($prefixesToRemove, '', $this->domain), getDomains()->domains)) {
                                $this->msg = __('message.valid_domain', ['name' => $domainValue]);
                                return false;
                            }
                            if (!$match) {
                                $this->msg = __('message.email_valid_domain', ['email' => $domainValue]);
                                return $match;
                            }
                        }
                    }
                }
            }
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
        return $this->msg;
    }
}
