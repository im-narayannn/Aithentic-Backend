<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FilterRequest extends FormRequest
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
        if ($this->filled('Country')) {
            $rules['Country'] = 'required';
            if ($this->filled('State')) {
                $rules['State'] = "required";
            }
            if ($this->filled('City')) {
                $rules['City'] = "required";
                $rules['State'] = "required";
            }
        }

        return $rules;
    }

    public function messages()
    {
        return [
            'Country.required' => 'Country is required.',
            'State.required' => 'State is required.',
            'City.required' => 'City is required.',
        ];
    }
}
