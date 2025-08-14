<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateAssignedMember extends FormRequest {
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize() {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules() {
        return [
            'AssignedEmail' => 'required|unique:ItemAssigned|max:320',
            'AssignedFirstName' => 'required|max:50',
            'AssignedEmployeeId' => 'required|unique:ItemAssigned,AssignedEmployeeId,NULL,ItemAssignedId,' .
                'ClientId,' . auth('api')->user()->userClientLink->ClientId
        ];
    }
}
