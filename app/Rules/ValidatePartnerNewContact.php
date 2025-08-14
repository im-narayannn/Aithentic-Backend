<?php

namespace App\Rules;

use App\Models\Company\CompanyContact;
use App\Models\Company\CompanyDomain;
use App\Models\User\User;
use Illuminate\Contracts\Validation\Rule;

class ValidatePartnerNewContact implements Rule
{
    protected $email;
    protected $name;
    protected $phone;
    protected $iso;
    protected $action;
    protected $companyId;
    protected $companyContactId;
    protected $domains;
    protected $count;
    protected $sameIdCount;
    protected $roleId;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($email, $name, $phone, $iso, ...$args)
    {
        $this->email = $email;
        $this->name = $name;
        $this->phone = $phone;
        $this->iso = $iso;
        $this->action = $args[0];
        $this->companyId = $args[1];
        $this->companyContactId = $args[2];
        $this->domains = $args[3] ?? [];
        $this->roleId = $args[4];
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
        if ($this->action == 'Add') {
            $this->checkPartnerAndCompanyContact();
        }

        /**
         * check if contact to be added is present in User table or not
         * if present then email must be added against same company for which user has registered
         */
        $companyId = User::where('Email', $this->email)
            ->join('UserClientLink as ucl', 'ucl.UserId', '=', 'User.UserId')
            ->distinct()
            ->select('CompanyId')
            ->first();

        $domains = CompanyDomain::whereIn('CompanyDomainId', $this->domains)
            ->pluck('CompanyDomainName', 'CompanyDomainId')->toArray();
        $domains = array_merge($domains, array_diff($this->domains, array_keys($domains)));

        if ($this->companyContactId) {
            $domainMatched = false;
            $email = CompanyContact::find($this->companyContactId)->ContactEmail;
            foreach ($domains as $domain) {
                if (str_ends_with(strtolower($email), strtolower($domain))) {
                    $domainMatched = true;
                }
            }
        }
        if (($companyId && $companyId->CompanyId != $this->companyId) ||
            ($this->companyContactId && isset($count) && $count[0]->count) ||
            (isset($domainMatched) && !$domainMatched)
        ) {
            return false;
        }
        if (isset($this->sameIdCount) && $this->sameIdCount[0]->count) {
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
        return __('message.contact_exists');
    }

    private function checkPartnerAndCompanyContact()
    {
        $this->count = CompanyContact::where('CompanyContactId', '<>', $this->companyContactId)
            ->where('ContactEmail', $this->email)
            ->selectRaw('count(ContactEmail) as count')
            ->get();

        if (!$this->companyContactId && !$this->count) {
            $companyContact = CompanyContact::where('ContactEmail', $this->email)->first();
            $this->companyContactId = !$companyContact ? null : $companyContact->CompanyContactId;
        }

        $this->sameIdCount = CompanyContact::join(
            'PartnerContact as pc',
            'pc.CompanyContactId',
            '=',
            'CompanyContact.CompanyContactId'
        )->join('Partner as p','p.PartnerId', 'pc.PartnerId')
            ->where('pc.CompanyContactId', $this->companyContactId)
            ->where('p.RoleId', $this->roleId)
            ->where('pc.Status', CompanyContact::ACTIVE)
            ->selectRaw('count(CompanyContact.ContactEmail) as count')
            ->get();
    }
}
