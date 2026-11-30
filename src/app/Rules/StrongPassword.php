<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Password strength: min 8 chars, ≥2 uppercase, ≥1 digit, ≥1 special char.
 * Matches the original Next.js app's password.ts rules.
 */
class StrongPassword implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            $fail('The password must be a string.');
            return;
        }

        if (strlen($value) < 8) {
            $fail('The password must be at least 8 characters.');
            return;
        }

        if (preg_match_all('/[A-Z]/', $value) < 2) {
            $fail('The password must contain at least 2 uppercase letters.');
            return;
        }

        if (!preg_match('/[0-9]/', $value)) {
            $fail('The password must contain at least 1 digit.');
            return;
        }

        if (!preg_match('/[$%&\/*!@#^_+=\-?.,;:]/', $value)) {
            $fail('The password must contain at least 1 special character ($%&/*!@#^_+=-?.,;:).');
        }
    }
}
