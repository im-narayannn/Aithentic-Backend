<?php

namespace App\Http\Requests;

use App\Models\User\User;
use App\Rules\CheckDomainExists;
use App\Rules\CheckEmailExists;
use App\Rules\ValidateEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ShareAithenticExperience extends FormRequest {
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
            'Email' => [
                'required',
                'email',
                'max:320',
                Rule::unique('User')->where(function ($query) {
                    return $query->where('UserStatus', '!=', User::DELETED)
                        ->where('UserStatus', '!=', User::CANCELLED);
                }),
                new ValidateEmail(),
                new CheckDomainExists(
                    $this->CompanyName ?? '',
                    $this->Type ?? '',
                    $this->UserId ?? ''
                )
            ]
        ];
    }
}
