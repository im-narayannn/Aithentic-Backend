<?php

namespace App\Rules;

use App\Models\User\User;
use App\Models\User\UserOtp;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Hash;

class CheckPassword implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($attr)
    {
        $this->attr = $attr;
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        if($attribute == 'CurrentPassword'){
            $password = User::where('UserId', auth('api')->user()->UserId)->first()->Password;
            if (!Hash::check($value, $password)) {
                return false;
            }
            return true;
        }else{
            $user = UserOtp::where('UserId',auth('api')->user()->UserId)->first();
            if($user->Otp == $value && Carbon::now() <= Carbon::parse($user->UpdatedAt)->addMinutes(30)){
                return true;
            }
            return false;
        }
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        if($this->attr == 'Password')
            return __('message.incorrect_password');
        return __('message.security_code');
    }
}
