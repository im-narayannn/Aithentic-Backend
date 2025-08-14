<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Rules\MicrosoftSubscriptionType;

class MicrosoftConnectorRequest extends FormRequest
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
            'ItemTechId' => 'required',
            'SubscriptionType' => ['required', new MicrosoftSubscriptionType],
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
            'ItemTechId.required' => 'The ItemTechId field is required.',
            'SubscriptionType.required' => 'The SubscriptionType field is required.',
        ];
    }
}
