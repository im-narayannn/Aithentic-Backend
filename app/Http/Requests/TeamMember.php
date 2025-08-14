<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\{
  User\UserClientLink as UserClientLinkModel,
  User\User as UserModel,
};
use App\Rules\EmployeeId;
use App\Rules\ValidateEmail;
use Illuminate\Validation\Rule;

class TeamMember extends FormRequest
{
  /**
   * @var string
   * case sensitive email from request
   */
  protected $email;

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
    $this->email = $this->Email;
    // make Email case insensitive
    $rules['FirstName'] = "max:50";
    $rules['LastName'] = "max:50";
    $this->merge(['Email' => strtolower($this->Email)]);
    $rules['EmployeeId'] = ['sometimes', 'required', new EmployeeId($this->Id)];
    $rules['LocationTypeId'] = "bail|required|exists:LocationType,LocationTypeId";
    $rules['UserRoleId'] = "bail|required|exists:UserRole,UserRoleId";
    $rules['Type'] = "bail|required";
    $rules['MobileNo'] = "bail|required";
    $rules['Position'] = "min:2|max:255";

    if ($this->get('Type') == 'Update') {
      $rules['Id'] = "bail|required|exists:User,UserId";
      $rules['Email'] = [
        'required',
        'email',
        'max:320',
        'unique:CompanyContact,ContactEmail,' . auth('api')->user()->userClientLink->CompanyId . ',CompanyId',
        Rule::unique('User')->ignore($this->Id, 'UserId'),
        new ValidateEmail,
        'ends_with:' . implode(',', array_map('strtolower', getCompanyDomains()))
      ];
      $rules['UserStatus'] = "required";
    } else {
      $rules['Email'] = [
        'required',
        'email',
        'max:320',
        'unique:CompanyContact,ContactEmail,' . auth('api')->user()->userClientLink->CompanyId . ',CompanyId',
        Rule::unique('User')->where(function ($q) {
          $q->where('UserStatus', '!=', UserModel::DELETED);
        }),
        new ValidateEmail,
        'ends_with:' . implode(',', array_map('strtolower', getCompanyDomains()))
      ];
    }

    return $rules;
  }

  public function messages()
  {
    return [
      'Position.min' => 'The position must be at least 2 characters.',
      'Position.max' => 'The position must not exceed 255 characters.',
      'Email.required' => 'Email is required.',
      'Email.unique' => 'This Email is already registered.',
      'Email.regex' => 'Only Business Email Are Authorised For Registeration!',
      'MobileNo.required' => 'Mobile Number is required.',
      'EmployeeId.required' => 'Employee Id is required',
      'EmployeeId.unique' => 'Employee Id already exists',
      'MobileNo.size' => 'Enter valid mobile number.',
      'UserStatus.required' => 'User Status is required.',
    ];
  }

  protected function passedValidation()
  {
    $this->merge(['Email' => $this->email]); // make Email case sensitive
  }

  public function withValidator($validator)
  {
    $validator->after(function ($validator) {
      if ($this->get('Type') == 'Update') {
        $user = auth('api')->user();
        $userId = $user->UserId;
        $company = $user->userClientLink;
        $userIds = [];

        if ($company->CompanyId) {
          $userIds = UserClientLinkModel::where("CompanyId", $company->CompanyId)
            ->distinct()
            ->pluck('UserId')
            ->toArray();
          array_push($userIds, $userId);
        }

        if ($userIds) {
          $this->validateEmail($validator, $userIds);
        }
      }
    });
  }

  public function validateEmail(&$validator, $userIds)
  {
    $users = UserModel::where('UserId', '!=', $this->Id)
      ->with('role', 'department', 'location')
      ->where('UserType', UserModel::TEAM_MEMBER)
      ->whereIn('UserID', $userIds)
      ->get();

    foreach ($users as $key => $user) {
      if (strtoupper($user->Email) === strtoupper($this->Email)) {
        $validator->errors()->add('Email', trans('message.email_already_exist'));
      }
    }
  }
}
