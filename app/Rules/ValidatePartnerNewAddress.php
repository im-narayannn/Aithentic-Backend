<?php

namespace App\Rules;

use App\Models\Company\CompanyAddress;
use Illuminate\Contracts\Validation\Rule;

class ValidatePartnerNewAddress implements Rule {

    protected $state;
    protected $city;
    protected $country;
    protected $str1;
    protected $str2;
    protected $zip;
    protected $action;
    protected $companyId;
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct(
        $state,
        $city,
        $country,
        $str1,
        $str2,
        $zip,
        $action,
        $companyId
    ) {
        $this->state = $state;
        $this->city = $city;
        $this->country = $country;
        $this->str1 = $str1;
        $this->str2 = $str2;
        $this->zip = $zip;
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
    public function passes($attribute, $value) {
        $count = CompanyAddress::selectRaw('count(*) as dataCount')
        ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'CompanyAddress.AddressBookId')
        ->where([
            'CompanyId' => $this->companyId,
            'ab.State' => $this->state,
            'ab.City' => $this->city,
            'ab.Country' => $this->country,
            'ab.StreetAddress1' => $this->str1,
            'ab.StreetAddress2' => $this->str2,
            'ab.Zip' => $this->zip,
        ])
        ->where('ab.AddressBookId', '<>', $value)
        ->get();
        if ($count[0]->dataCount) {
            return false;
        }
        return true;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message() {
        return __('message.already_exists', ['name' => 'Address']);
    }
}
