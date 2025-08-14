<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class IpSubnet implements ValidationRule
{
    protected array $invalidSubnets = [];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_array($value)) {
            $fail('The ' . $attribute . ' must be an array of IP subnets.');
            return;
        }

        foreach ($value as $ipSubnet) {
            if (!preg_match(IPSUBNET_REGEX, $ipSubnet) || !checkInternalIPSubnet($ipSubnet)) {
                $this->invalidSubnets[] = $ipSubnet;
            }
        }

        if (!empty($this->invalidSubnets)) {
            $list = implode(', ', $this->invalidSubnets);
            $fail("Invalid input for {$list}. Please enter a valid IP subnet in the format ‘X.X.X.X/Y’. See our guide here for any questions.");
        }
    }
}
