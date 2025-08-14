<?php

namespace App\Http\Requests;

use App\Rules\ValidateEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileRequest extends FormRequest {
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
        return [
            'FirstName' => 'max:50',
            'LastName' => 'max:50',
            'Email' => [
                'email',
                'max:320',
                Rule::unique('CompanyContact', 'ContactEmail')
                ->ignore($this->Email, 'ContactEmail'),
                Rule::unique('User')
                    ->ignore($this->UserId, 'UserId'),
                new ValidateEmail
            ],
            'Zip' => 'max:10',
        ];
    }

    public function messages() {
        return [
            'Zip.max' => 'The zip code should not be greater than 10 characters.',
            'Email.required' => 'Email is required.',
            'Email.unique' => 'This Email is already registered.'
        ];
    }
}
