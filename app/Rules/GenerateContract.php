<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class GenerateContract implements Rule
{
    protected $contactId;
    protected $contactEmail;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($contactId, $contactEmail)
    {
        $this->contactId = $contactId;
        $this->contactEmail = $contactEmail;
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
        
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'The validation error message.';
    }
}
