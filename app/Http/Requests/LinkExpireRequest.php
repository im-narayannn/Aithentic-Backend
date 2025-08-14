<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LinkExpireRequest extends FormRequest
{
  /**
   * Determine if the user is authorized to make this request.
   *
   * @return bool
   */
  public function authorize()
  {
    return true;
  }

  /**
   * Get the validation rules that apply to the request.
   *
   * @return array
   */
  public function rules()
  {
    if ($this->Type == 'Partner') {
      if ($this->Mode == "register") {
        $rules['RoleId'] = 'required';
        $rules['CountryIso'] = 'required';
        $rules['MobileNo'] = 'required';
      }
    } else {
      $rules['Email'] = 'required|email|max:320';
    }
    return $rules;
  }

  public function messages()
  {
    return [
      'Email.required' => 'Email is required.',
      'Email.exists' => 'This Email does not exist.',
      'Email.regex' => 'Only Business Email Are Authorised For Registeration!',
    ];
  }
}
