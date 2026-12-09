<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class Iso8601DateTime
{
    private const PATTERN = '/\A(\d{4})-(\d{2})-(\d{2})T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?(?:Z|[+-](?:(?:0\d|1[0-3]):[0-5]\d|14:00))\z/';

    public static function parse(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match(self::PATTERN, $value, $matches) !== 1) {
            return null;
        }

        if (! checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            return null;
        }

        $parsed = date_parse($value);

        if ($parsed['error_count'] > 0 || $parsed['warning_count'] > 0) {
            return null;
        }

        return CarbonImmutable::parse($value);
    }

    public static function normalizeForTimezone(mixed $value, string $timezone): mixed
    {
        $dateTime = self::parse($value);

        if ($dateTime === null) {
            return $value;
        }

        return $dateTime->setTimezone($timezone)->format('Y-m-d\TH:i:s.uP');
    }
}
