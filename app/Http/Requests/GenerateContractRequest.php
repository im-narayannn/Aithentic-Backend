<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Rules\CheckDistinctContractContactEmail;
use App\Rules\ValidateEmail;

class GenerateContractRequest extends FormRequest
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
    $rules = [];
    for ($i = 0; $i < count($this->ContactPersons); $i++) {
      if(array_key_exists('ContactEmail', $this->ContactPersons[$i]) && $this->ContactPersons[$i]['ContactEmail']) {
        $rules["ContactPersons.*.ContactEmail"] = ['distinct', new ValidateEmail($this->ContactPersons[$i]['ContactEmail']), new CheckDistinctContractContactEmail($this->EmailInviteContactId)];
      }
    }
    return $rules;
  }

  /**
   * return validation message
   */
  public function messages()
  {
    return [
      'ContactPersons.*.ContactEmail.distinct' => 'You have already used same email'
    ];
  }

  /**
   * return attribute names
   */
  public function attributes()
  {
    return [
      'ContactPersons.*.ContactEmail' => 'ContactEmail'
    ];
  }
}
