<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class NewPasswordRequirements implements ValidationRule
{
    public function validate(
        string $attribute,
        mixed $value,
        Closure $fail
    ): void {
        if (! is_string($value) || $value === '') {
            return;
        }

        if (Str::length($value) < 8) {
            $fail('The password must be at least 8 characters long.');
        }

        if (preg_match('/[a-z]/', $value) !== 1) {
            $fail('The password must contain at least one lowercase letter.');
        }

        if (preg_match('/[A-Z]/', $value) !== 1) {
            $fail('The password must contain at least one uppercase letter.');
        }

        if (preg_match('/[0-9]/', $value) !== 1) {
            $fail('The password must contain at least one number.');
        }

        if (preg_match('/[\x21-\x2F\x3A-\x40\x5B-\x60\x7B-\x7E]/', $value) !== 1) {
            $fail('The password must contain at least one ASCII punctuation or symbol character.');
        }
    }
}
