<?php

declare(strict_types=1);

namespace App\Http\Requests\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A non-negative amount with at most two decimal places, written as the plain decimal Money::fromString() reads:
 * `numeric` alone accepts `1e2`, `.50` and `+50`, which Money refuses.
 */
final class AmountRule implements ValidationRule
{
    public const PATTERN = '/^\d+(\.\d{1,2})?$/';

    public function validate(
        string $attribute,
        mixed $value,
        Closure $fail,
    ): void {
        // Numbers are read as their string form, like Laravel's `regex` rule (a JSON body carries them unquoted)
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            $message = $fail('validation.regex');
            $message->translate();

            return;
        }

        if (preg_match(self::PATTERN, (string) $value) !== 1) {
            $message = $fail('validation.regex');
            $message->translate();
        }
    }
}
