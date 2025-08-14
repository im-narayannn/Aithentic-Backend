<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ComposeMessage extends FormRequest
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
            'To' => 'required',
            'IsPublic' => 'required|in:0,1',
            'ClientMessageSubject' => 'required',
            'ClientMessageDetail' => 'required',
            'ItemTechId' => 'array|exists:ItemTech,ItemTechId',
            'ContractId' => 'array|exists:Contract,ContractId'
        ];
    }

    public function attributes()
    {
        return [
            'AssetId' => 'Asset Id',
            'ContractId' => 'Contract Id',
            'To' => 'Recipient'
        ];
    }
}
