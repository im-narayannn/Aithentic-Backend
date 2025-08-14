<?php

namespace App\Rules;

use App\Models\User\UserInviteEmail;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Rule;

class Token implements Rule
{
    protected $email;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($email)
    {
        $this->email = $email;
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
        if($value) {
            $userEmail = UserInviteEmail::where([
                'Email' => $this->email, 
                'Token' => $value, 
                'Status' => UserInviteEmail::ACTIVE
            ])->first();
            if($userEmail)
                return !(Carbon::createFromFormat('Y-m-d H:i:s', $userEmail->CreatedAt)->addMinutes(config('app.member_link_expire'))->toDateTimeString() < Carbon::now('UTC')->toDateTimeString());
            else
                return false;
        }
        return true;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.link_expired');
    }
}
