<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class UniqueNormalizedEmail implements ValidationRule
{
    public const MESSAGE =
        'This email address is already registered. Please sign in or reset your password.';

    public function __construct(
        private readonly ?int $ignoreUserId = null
    ) {
    }

    public function validate(
        string $attribute,
        mixed $value,
        Closure $fail
    ): void {
        if (! is_string($value)) {
            $fail('Please enter a valid email address.');

            return;
        }

        $email = Str::lower(trim($value));

        $query = User::query()
            ->whereRaw('LOWER(TRIM(email)) = ?', [$email]);

        if ($this->ignoreUserId !== null) {
            $query->where('id', '<>', $this->ignoreUserId);
        }

        if ($query->exists()) {
            $fail(self::MESSAGE);
        }
    }
}