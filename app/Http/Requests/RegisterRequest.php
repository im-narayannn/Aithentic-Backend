<?php

namespace App\Http\Requests;

use App\Rules\CheckDomainExists;
use App\Rules\CheckEmailExists;
use App\Rules\ValidateEmail;
use Illuminate\Foundation\Http\FormRequest;


class RegisterRequest extends FormRequest {
  const BAIL_REQUIRED = "bail|required";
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
    $rules['FirstName'] = "bail|required|max:50";
    $rules['LastName'] = "bail|required|max:50";
    $rules['CountryCode'] = self::BAIL_REQUIRED;
    $rules['RoleId'] = "bail|required|exists:ClientRole,ClientRoleId";
    $rules['MobileNo'] = self::BAIL_REQUIRED;

    if (!$this->Type) {
      $rules['CompanyName'] = ["bail", "required"];
    } else {
      $rules['CompanyName'] = self::BAIL_REQUIRED;
    }

    $rules['Email'] = [
      'bail',
      'regex:' . REGISTER_EMAIL_REGEX,
      'required',
      'email',
      'max:320',
      new CheckEmailExists(
        $this->CompanyName,
        $this->RoleId,
        $this->UserId
      ),
      new ValidateEmail
    ];

    return $rules;
  }

  public function messages() {
    return [
      'FirstName.required' => 'First Name is required.',
      'LastName.required' => 'Last Name is required.',
      'CountryCode.required' => 'Country code is required.',
      'Email.required' => 'Email is required.',
      'Email.unique' => 'This Email is already registered.',
      'Email.regex' => 'Only Business Email Are Authorised For Registeration!',
      'RoleId.required' => 'Role ID is required.',
      'RoleId.exists' => 'Role ID does not exist .',
      'MobileNo.required' => 'Mobile Number is required.',
      'MobileNo.size' => 'Enter valid mobile number.',
      'CompanyName.required' => 'Company Name is required.',
      'CompanyName.unique' => 'Company Name already exists'
    ];
  }
}
