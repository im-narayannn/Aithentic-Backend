<?php

namespace App\Http\Requests;

use App\Rules\ValidateEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;

class Assistance extends FormRequest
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
            'FirstName' => 'required|max:50',
            'LastName' => 'required|max:50',
            'CompanyName' => 'required',
            'RoleId' => 'required|exists:ClientRole,ClientRoleId',
            'Email' => ['required', 'email', 'unique:Enquiry', new ValidateEmail],
            'Problem' => 'required',
            // 'DetailInfo' => 'required'
        ];
    }

    public function messages()
    {
        return [
            'Email.regex' => 'Only Business Email Are Authorised For Registeration!',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json(
            [
                'status' => Response::HTTP_UNPROCESSABLE_ENTITY,
                'errors' => $validator->errors()
            ],
            Response::HTTP_UNPROCESSABLE_ENTITY
        ));
    }
}
