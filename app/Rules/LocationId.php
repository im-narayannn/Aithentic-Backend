<?php

namespace App\Rules;

use App\Models\{
    Address\AddressBook,
    LocationType,
    User\UserClientLink
};
use Illuminate\Contracts\Validation\Rule;

class LocationId implements Rule {

    protected $locationTypeId;
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($locationTypeId) {
        $this->locationTypeId = $locationTypeId;
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value) {
        return !checkLocationExists(
            auth('api')->user()->userClientLink->ClientId,
            $value,
            $this->locationTypeId
        );
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message() {
        return __('message.locationname_already_exists');
    }
}
