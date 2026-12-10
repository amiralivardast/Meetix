<?php

namespace App\Support;

class IranianPhoneNumber
{
    private const DIGIT_TRANSLATION = [
        '۰' => '0',
        '۱' => '1',
        '۲' => '2',
        '۳' => '3',
        '۴' => '4',
        '۵' => '5',
        '۶' => '6',
        '۷' => '7',
        '۸' => '8',
        '۹' => '9',
        '٠' => '0',
        '١' => '1',
        '٢' => '2',
        '٣' => '3',
        '٤' => '4',
        '٥' => '5',
        '٦' => '6',
        '٧' => '7',
        '٨' => '8',
        '٩' => '9',
    ];

    public static function normalize(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $normalized = strtr($value, self::DIGIT_TRANSLATION);
        $normalized = preg_replace('/(?:[\s\p{Z}]|-)+/u', '', $normalized);

        if ($normalized === null) {
            return $value;
        }

        if (str_starts_with($normalized, '+98')) {
            return '0'.substr($normalized, 3);
        }

        if (str_starts_with($normalized, '0098')) {
            return '0'.substr($normalized, 4);
        }

        return $normalized;
    }
}
