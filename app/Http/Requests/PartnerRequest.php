<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Rules\BusinessUrl;
use App\Rules\PartnerAddress;
use App\Rules\PartnerCompanyName;
use App\Rules\PartnerExists;
use App\Rules\ValidateEmail;

class PartnerRequest extends FormRequest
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
    $rules['ClientRoleId'] = [
      "bail",
      "required",
      "exists:ClientRole,ClientRoleId",
      new PartnerExists($this->CompanyId, $this->Action)
    ];

    $rules['CompanyId'] = [
      "bail",
      "required_without:CompanyName",
      new PartnerCompanyName($this->CompanyId, $this->CompanyName)
    ];

    if ($this->Action == 'Add') {
      $rules['CompanyName'] =
        "bail|required_without:CompanyId|" .
        "unique:Company,CompanyName,Deleted,CompanyStatus";
    } else {
      $rules['CompanyName'] =
        "bail|required_without:CompanyId|" .
        "unique:Company,CompanyName," .
        $this->CompanyId . ",CompanyId";
    }

    $rules['Country'] = "required";

    $rules['BusinessUrl'] = [
      'bail',
      'array',
      'required',
      'max:320',
      $this->Action == 'Edit' ?
        new ValidateEmail(true) :
        new ValidateEmail(true, true),
      new BusinessUrl($this->CompanyId, $this->Contacts, $this->CompanyName)
    ];

    $rules['Addresses'] = [
      new PartnerAddress($this->CompanyId)
    ];

    return $rules;
  }

  public function messages()
  {
    return [
      'CompanyId.required_without' => 'Company name is required',
      'CompanyName.required_without' => 'Company name is required',
      'BusinessUrl.required' => 'Business url is required',
      'BusinessUrl.unique' => 'Business url already exists',
      'Country.required' => 'Country is required',
    ];
  }
}
