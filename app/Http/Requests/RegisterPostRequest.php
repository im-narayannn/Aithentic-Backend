<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

class RegisterPostRequest extends FormRequest {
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
    public function rules(Request $request){
        return [
            'phone' => 'required',
            'email' => ['required', 'email', 'max:320', 'exists:clients,client_email'],
            'ccode' => 'required'
        ];
    }
    public function messages() {
        return [
            'ccode' => 'Please select country code.',
            'phone.required' => 'Please enter company name.',
            'email.required' => 'Please enter email address.',
            'email.email' => 'Please enter valid email address.',
        ];
    }
}
