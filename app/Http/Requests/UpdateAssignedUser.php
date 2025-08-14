<?php

namespace App\Http\Requests;

use App\Rules\CheckAssigned;
use App\Rules\UpdateAssignedUser as RulesUpdateAssignedUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAssignedUser extends FormRequest {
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
            'AssignedFirstName' => ['max:50'],
            'AssignedLastName' => ['max:50'],
            'AssignedEmail' => ['nullable', 'sometimes', 'max:320'],
            'AssignedEmployeeId' => ['nullable', 'sometimes']
        ];
    }

    public function messages() {
        return [
            'AssignedFirstName.max' => 'The first name should not be greater than 50 characters.',
            'AssignedLastName.max' => 'The last name should not be greater than 50 characters.',
            'AssignedEmail.max' => 'The email should not be greater than 320 characters.',
        ];
    }
}
