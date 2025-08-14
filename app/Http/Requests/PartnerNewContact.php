<?php

namespace App\Http\Requests;

use App\Rules\ValidatePartnerNewContact;
use Illuminate\Foundation\Http\FormRequest;

class PartnerNewContact extends FormRequest {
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
            "CompanyContactId" => [
                new ValidatePartnerNewContact(
                    $this->ContactEmail,
                    $this->ContactName,
                    $this->ContactPhone,
                    $this->CountryIso,
                    $this->Action,
                    $this->CompanyId,
                    $this->CompanyContactId,
                    $this->BusinessUrl,
                    $this->CompanyRoleId
                )
                ],
            "ContactEmail" => 'max:320',
        ];
    }

    public function messages() {
        return [
            'ContactEmail.max' => 'The email should not be greater than 320 characters.',
        ];
    }
}
