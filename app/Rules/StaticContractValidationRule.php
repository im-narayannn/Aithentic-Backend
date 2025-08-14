<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class StaticContractValidationRule implements Rule
{
    /**
     * @var string
     */
    protected $message = 'Static contract should have atleast 1 Technology.!';

    /**
     * @var string
     */
    private $string = 'IsStatic';

    /**
     *
     */
    public function __construct()
    {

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
        if($attribute == $this->string && $value == true && sizeof(request()->get('Technology')) > 0)
            return true;
        else if($attribute == $this->string && $value != true)
            return true;

        return false;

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
