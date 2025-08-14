<?php

namespace App\Http\Requests;

use App\Rules\Url;
use App\Rules\ValidateEmail;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class BrandRequest extends FormRequest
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
            'Name' => 'required|unique:Brand,BrandName,Deleted,BrandStatus',
            'Domain' => ['bail', 'array', 'required', new Url, new ValidateEmail(true, true)],
            'Country' => 'required',
            'mode' => 'required'
        ];
    }

    public function attributes()
    {
        return [
            'Name' => 'Name'
        ];
    }
}
