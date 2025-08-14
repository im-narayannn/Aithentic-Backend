<?php

namespace Aithentic\Account\Http\Requests;

use App\Rules\ArrayAtLeastOneRequired;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;

class AccountCancelRequest extends FormRequest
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
        $request = Request::all();
        $rules = [];
        $rules['Reason'] = ['required', 'array', new ArrayAtLeastOneRequired()];
        return $rules;
    }

    public function messages()
    {
        return [
            'Reason.required' => __('message.cancel_request_reason_required'),
            'Reason.array' => __('message.cancel_request_reason_array')
        ];
    }
}
