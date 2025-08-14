<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Rules\LocationId;
use App\Rules\IpSubnet;

class LocationRequest extends FormRequest {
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
    if ($this->method() == "GET") {
      $rules['Id'] = "required";
      return $rules;
    }

    $rules['LocationTypeName'] = [
      'required',
      new LocationId($this->Id)
    ];

    $rules['Country'] = "bail|required";
    $rules['Type'] = "bail|required";

    if ($this->get('Type') == 'Update') {
      $rules['Id'] = "bail|required|exists:LocationType,LocationTypeId";
    }

    $rules['IPSubnets'] = [
      'nullable',
      new IpSubnet($this->IPSubnets),
      'max:50'
    ];
    $rules['Zip'] = "max:10";

    return $rules;
  }


  public function messages()  {

    return [
      "Id" => trans('message.id_is_requried'),
      'LocationTypeName.required' => 'Location name is required.',
      'LocationTypeName.unique' => 'Location name already exists.',
      'Id.required' => 'ID is required.',
      'Country.required' => 'Country is required .',
      'IPSubnets.max' => __('message.max_ipsubnets'),
      'Zip.max' => 'Zip code should not be more than 10 characters.'
    ];
  }

  public function attributes() {
    return [
      'LocationReference' => 'Location Id'
    ];
  }
}
