<?php

namespace App\Http\Requests;

use App\Rules\ValidateContactEmail;
use Illuminate\Foundation\Http\FormRequest;

class CompanyContact extends FormRequest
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
            'CompanyId' => 'required',
            'BusinessUrl' => 'required|array',
            'ContactEmail' => new ValidateContactEmail($this->BusinessUrl, $this->PartnerId)
        ];
    }
}
