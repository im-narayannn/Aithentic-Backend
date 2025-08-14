<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MicrosoftSubscriptionType implements ValidationRule
{

    CONST PAID = 'paid';
    CONST FREE = 'free';

    /**
     * Run the validation rule.
     *
     * @param  \Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $allowedValues = [self::PAID, self::FREE];

        if (!in_array(strtolower($value), $allowedValues, true)) {
            $fail("The {$attribute} must be either 'paid' or 'free'.");
        }
    }
}
