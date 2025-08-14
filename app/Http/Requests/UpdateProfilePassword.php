<?php

namespace App\Http\Requests;

use App\Rules\CheckPassword;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfilePassword extends FormRequest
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
            'Password' => 'bail|required|confirmed|regex:/^(?=.*?[A-Z])(?=.*?[a-z])(?=.*?[0-9])(?=.*?[\/.,<>:;~`*()"\'#?!@$%^&*-]).{8,32}$/',
            'Password_confirmation' => 'required',
            'SecurityCode' => ['required', new CheckPassword('SecurityCode')]
        ];
    }
}
