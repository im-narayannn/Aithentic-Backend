<?php

namespace App\Rules;

use App\Models\Company\CompanyAddress;
use Illuminate\Contracts\Validation\Rule;

class PartnerAddress implements Rule
{
    protected $message;
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($companyId)
    {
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
        $companyAddress = CompanyAddress::join('AddressBook as ab', 'ab.AddressBookId', '=', 'CompanyAddress.AddressBookId')
                            //->where('CompanyAddress.CompanyAddressId', $addr['CompanyAddressId'])
                            ->select('CompanyAddressId', 'StreetAddress1', 'StreetAddress2', 'State', 'City', 'Country', 'Zip', 'ClientIdAddedBy')
                            ->where('CompanyId', $this->companyId)
                            ->get();
        $groupedAddress = $companyAddress->groupBy('CompanyAddressId');
        foreach($value as $key => $address) {
            foreach($address as $addr) {
                if(array_key_exists('Country', $addr)) {
                    foreach($companyAddress as $compAddress) {
                        if($compAddress['CompanyAddressId'] != $addr['CompanyAddressId'] && $addr['State'] == $compAddress['State'] && $compAddress['City'] == $addr['City'] && $compAddress['StreetAddress1'] == $addr['StreetAddress1'] && $compAddress['Country'] == $addr['Country'] && $compAddress['StreetAddress2'] == $addr['StreetAddress2']) {
                            $this->message = __('message.already_exists', ['name' => 'Address']);
                            return false;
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
        return $this->message;
    }
}
