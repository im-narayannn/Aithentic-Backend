<?php

namespace App\Rules;

use App\Models\Request\SuspendRequest;
use Illuminate\Contracts\Validation\Rule;

class InvalidArgumentRule implements Rule
{
    /**
     * @var string
     */
    protected $message = 'Invalid argument request for requested operation ';

    /**
     * @var bool
     */
    public $checkValue =false;
    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value): bool
    {
       /* if ($attribute == 'status' && (!$value || $value == 0)) {
            $this->message = __('message.invalid_argument_request');
            return true;
        }
       */
        if ($attribute == 'requestFor') {
            $this->checkValue = ($value == SuspendRequest::SUSPEND or $value == SuspendRequest::REACTIVATE or $value == SuspendRequest::WITHDRAWSUSPEND) ?
                $this->checkValue = true : $this->checkValue;
            $this->message = $this->message . $value;
            return $this->checkValue;
        }
        return false;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message(): string
    {
        return $this->message;
    }
}
