<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FilterLocationRequest extends FormRequest {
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
        $rules['data'] = 'required';
        return $rules;
    }

    public function messages() {
        return [
            'data.required' => 'data is required.',
            'Country.required' => 'Country is required.',
            'State.required' => 'State is required.',
            'City.required' => 'City is required.',
        ];
    }
}
