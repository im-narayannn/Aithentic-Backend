<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CountryStateCityRequest extends FormRequest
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
        $rules['Type'] = 'required';
        if ($this->get('Type') == 'State') {
            $rules['CountryId'] = 'sometimes|required';
        }
        if ($this->get('Type') == 'City') {
            $rules['StateId'] = "sometimes|required";
        }

        return $rules;
    }

    public function messages()
    {
        return [
            'CountryId.required' => 'Country Id is required.',
            'StateId.required' => 'State Id is required.',
            'Type.required' => 'Type is required.',
        ];
    }
}
