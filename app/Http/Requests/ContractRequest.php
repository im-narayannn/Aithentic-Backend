<?php

namespace App\Http\Requests;

use App\Rules\StaticContractValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use App\Rules\CheckDistinctContractContactEmail;
use App\Rules\ValidateEmail;

class ContractRequest extends FormRequest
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
    $contactPersons = (array)$this->PdfContact;
    $rules['StartDate'] =  'required|date_format:Y-m-d H:i:s';
    $rules['EndDate'] =  'required|date_format:Y-m-d H:i:s';
    $rules['IsStatic'] =  ['required','boolean', new StaticContractValidationRule()];

    $keys = array_keys($contactPersons);
    for ($i = 0; $i < count($keys); $i++) {
      if($contactPersons[$keys[$i]]['ContactEmail'] != null)
        $rules["PdfContact.*.ContactEmail"] = ['distinct', new ValidateEmail(false), new CheckDistinctContractContactEmail($this->EmailInviteContactId)];
    }
    return $rules;
  }

  /**
   * return validation message
   */
  public function messages()
  {
    return [
      'PdfContact.*.ContactEmail.distinct' => 'You have already used same email'
    ];
  }
}
