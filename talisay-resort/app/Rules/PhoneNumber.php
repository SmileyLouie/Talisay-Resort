<?php

namespace App\Rules;

use App\Support\SignupChecks;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A working contact number. Mobile numbers (09…, +63 9…) get the full sign-up check, so
 * made-up numbers like 09111111111 fail; landlines such as (053) 123-4567 are still accepted.
 */
class PhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($message = self::check($value)) {
            $fail($message);
        }
    }

    public static function check(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^[0-9+()\-\s]{7,20}$/', $value) || preg_match_all('/\d/', $value) < 7) {
            return 'Enter a valid phone number.';
        }

        $digits = preg_replace('/\D/', '', $value);
        if (preg_match('/^(09|639|9\d{9}$)/', $digits)) {
            return SignupChecks::phone($value, false);
        }

        if (preg_match('/(\d)\1{5,}/', $digits) || count(array_unique(str_split($digits))) <= 2) {
            return 'This phone number looks made up. Enter the number you actually use.';
        }

        return null;
    }
}
