<?php

namespace App\Http\Requests;

use App\Rules\ValidateEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class UpdateEmail extends FormRequest {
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
            'Email' => [
                'required',
                'email',
                'max:320',
                'unique:User,Email',
                new ValidateEmail
            ],
            'OldEmail' => [
                'required',
                'email',
                'max:320',
                'exists:User,Email',
                new ValidateEmail
            ]
        ];
    }

    public function messages() {
        return [
            'OldEmail.regex' => 'Only Business Email Are Authorised For Registeration!',
            'Email.required' => 'Email is required.',
            'Email.unique' => 'This Email is already registered.',
            'Email.regex' => 'Only Business Email Are Authorised For Registeration!',
        ];
    }

    protected function failedValidation(Validator $validator) {
        throw new HttpResponseException(
            response()->json(
                [
                    'status' => Response::HTTP_UNPROCESSABLE_ENTITY,
                    'message' => $validator->errors()
                ],
                Response::HTTP_UNPROCESSABLE_ENTITY
            )
        );
    }
}
