<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class ContractActionRule implements Rule
{
    /**
     * @var string
     */
    protected $message = 'Requested Action is not valid.';

    /**
     * @var string
     */
    private $string = 'CancelContract';
    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        if($value != $this->string)
            return false;

        return true;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return $this->message;
    }
}
