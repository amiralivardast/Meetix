<?php

namespace App\Rules;

use App\Support\Iso8601DateTime;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class Iso8601DateTimeWithOffset implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (Iso8601DateTime::parse($value) === null) {
            $fail('The :attribute must be an ISO 8601 date-time with a timezone offset.');
        }
    }
}
