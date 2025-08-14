<?php

namespace App\Http\Requests;

use App\Models\Contract\Contract;
use Illuminate\Foundation\Http\FormRequest;

class UpdateContractStatus extends FormRequest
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
        $contract = Contract::find($this->ContractId);
        return [
            'StartDate' => 'bail|nullable|required_if:Status,Suspend|date_format:Y-m-d|after:'.date_format(date_create_from_format('Y-m-d H:i:s', $contract->StartDate), 'Y-m-d'), 
            'EndDate' => 'bail|nullable|required_if:Status,Suspend|date_format:Y-m-d|before:'.date_format(date_create_from_format('Y-m-d H:i:s', $contract->EndDate), 'Y-m-d')
        ];
    }

    public function messages()
    {
        return [
            'StartDate.date' => 'Enter valid date',
            'StartDate.after' => 'StartDate must be greater than Contract StartDate',
            'EndDate.date' => 'Enter valid date',
            'EndDate.before' => 'EndDate must be smaller than Contract EndDate'
        ];
    }
}
