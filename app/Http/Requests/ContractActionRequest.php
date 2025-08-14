<?php

namespace App\Http\Requests;

use App\Rules\ContractActionRule;
use Illuminate\Foundation\Http\FormRequest;

class ContractActionRequest extends FormRequest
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
            'RequestAction' => ['required', new ContractActionRule()],
            'Status'=> 'required|string',
            'ContractId' => 'required|integer',
            'CompanyId' => 'required|integer',
            'To' => 'required_if:Status,Active|required_if:Status,Accept',
            'Description' =>'required_if:Status,Active|required_if:Status,Accept',
        ];
    }
}
