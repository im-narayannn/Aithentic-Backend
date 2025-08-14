<?php

namespace App\Http\Requests;

use App\Rules\ValidatePartnerNewAddress;
use Illuminate\Foundation\Http\FormRequest;

class PartnerNewAddress extends FormRequest {
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize() {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules() {
        return [
            "CompanyAddressId" => [
                new ValidatePartnerNewAddress(
                    $this->State,
                    $this->City,
                    $this->Country,
                    $this->StreetAddress1,
                    $this->StreetAddress2,
                    $this->Zip,
                    $this->AddressAction,
                    $this->CompanyId
                )
            ],
            "Country" => "required",
            "Zip" => 'max:10',
        ];
    }

    public function messages() {
        return [
            'Zip.max' => 'The zip code should not be greater than 10 characters.',
        ];
    }
}
