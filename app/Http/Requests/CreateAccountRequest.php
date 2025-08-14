<?php

namespace App\Http\Requests;

use App\Rules\Token;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class CreateAccountRequest extends FormRequest {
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
    public function rules(Request $request) {
        $rules['Password'] = 'required|string|confirmed|regex:/^(?=.*?[A-Z])(?=.*?[a-z])(?=.*?[0-9])(?=.*?[\/.,<>:;~`*()"\'#?!@$%^&*-]).{8,}$/';
        $rules['Email'] = 'required|email|max:320|exists:User';
        $rules['Password_confirmation'] = 'required';
        $rules['Token'] = [new Token($this->Email)];
        return $rules;
    }

    public function messages() {
        return [
            'Email.required' => 'Email is required.',
            'Email.exists' => 'This Email is not registered with us.',
            'Email.regex' => 'Only Business Email Are Authorised For Registeration!',
        ];
    }

    protected function failedValidation(Validator $validator) {
        throw new HttpResponseException(response()->json(
            [
                'status' => Response::HTTP_UNPROCESSABLE_ENTITY,
                'message' => $validator->errors()
            ],
            Response::HTTP_UNPROCESSABLE_ENTITY
        ));
    }
}
