<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CostSavingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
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
            'ItemTechId' => 'required',
        ];
    }

     /**
     * Custom error messages for validation.
     *
     * @return array
     */
    public function messages()
    {
        return [
            'ItemTechId.required' => 'The ItemTechId is required.'
        ];
    }
}
