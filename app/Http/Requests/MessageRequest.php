<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;


class MessageRequest extends FormRequest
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
        $rules['ItemTechId'] = 'required|exists:ItemTech,ItemTechId';
        $rules['ClientMessageSubject'] = "bail|required";
        $rules['ClientMessageDetail'] = "bail|required";
        $rules['IsPublic'] = "bail|required";
        $rules['UserIdTo'] = "bail|required";
        
        
        return $rules;
    }
    public function messages()
    {
        return [
            'ItemTechId.required' => 'ItemTechId is required.',
            'ItemTechId.exists' => 'ItemTechId is doesnot exist.',
            'ClientMessageSubject.required' => 'ClientMessageSubject is required .',
            'ClientMessageDetail.required' => 'ClientMessageDetail is  required.',
            'IsPublic.required' => 'IsPublic is  required.',
            'UserIdFrom.required' => 'UserIdFrom is  required.',
            'UserIdTo.required' => 'UserIdTo is  required.',
        ];
    }
}
