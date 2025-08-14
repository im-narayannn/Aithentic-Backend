<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class UpdatePassword extends FormRequest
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
        return [
            'Token' => 'required',
            'Email' => 'required|email|exists:User|max:320',
            'Password' => 'required|string|confirmed||regex:/^(?=.*?[A-Z])(?=.*?[a-z])(?=.*?[0-9])(?=.*?[\/.,<>:;~`*()"\'#?!@$%^&*-]).{8,32}$/',
            'Password_confirmation' => 'required'
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json(
            ['status' => Response::HTTP_UNPROCESSABLE_ENTITY, 'message' => $validator->errors()],
            Response::HTTP_UNPROCESSABLE_ENTITY
        ));
    }
}
