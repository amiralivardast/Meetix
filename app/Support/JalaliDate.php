<?php

namespace App\Support;

use DateTimeImmutable;

class JalaliDate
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

    public static function toGregorianDate(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtr($value, self::DIGIT_TRANSLATION);

        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $matches) !== 1) {
            return null;
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if ($year < 1 || $year > 3177 || $month < 1 || $month > 12 || $day < 1) {
            return null;
        }

        $maximumDay = match (true) {
            $month <= 6 => 31,
            $month <= 11 => 30,
            default => self::daysInEsfand($year),
        };

        if ($day > $maximumDay) {
            return null;
        }

        [$gregorianYear, $gregorianMonth, $gregorianDay] = self::convertToGregorian($year, $month, $day);

        return sprintf('%04d-%02d-%02d', $gregorianYear, $gregorianMonth, $gregorianDay);
    }

    private static function daysInEsfand(int $year): int
    {
        $firstDay = self::convertToGregorian($year, 12, 1);
        $nextYear = self::convertToGregorian($year + 1, 1, 1);

        $firstDate = new DateTimeImmutable(sprintf('%04d-%02d-%02d', ...$firstDay));
        $nextDate = new DateTimeImmutable(sprintf('%04d-%02d-%02d', ...$nextYear));

        return (int) $firstDate->diff($nextDate)->format('%a');
    }

    /**
     * @return array{int, int, int}
     */
    private static function convertToGregorian(int $year, int $month, int $day): array
    {
        $year += 1595;
        $days = -355668
            + (365 * $year)
            + (int) ($year / 33) * 8
            + (int) ((($year % 33) + 3) / 4)
            + $day
            + ($month <= 7
                ? ($month - 1) * 31
                : (($month - 7) * 30) + 186);

        $gregorianYear = 400 * (int) ($days / 146097);
        $days %= 146097;

        if ($days > 36524) {
            $gregorianYear += 100 * (int) (--$days / 36524);
            $days %= 36524;

            if ($days >= 365) {
                $days++;
            }
        }

        $gregorianYear += 4 * (int) ($days / 1461);
        $days %= 1461;

        if ($days > 365) {
            $gregorianYear += (int) (($days - 1) / 365);
            $days = ($days - 1) % 365;
        }

        $gregorianDay = $days + 1;
        $monthLengths = [
            0,
            31,
            self::isGregorianLeapYear($gregorianYear) ? 29 : 28,
            31,
            30,
            31,
            30,
            31,
            31,
            30,
            31,
            30,
            31,
        ];

        for ($gregorianMonth = 1; $gregorianMonth <= 12; $gregorianMonth++) {
            if ($gregorianDay <= $monthLengths[$gregorianMonth]) {
                break;
            }

            $gregorianDay -= $monthLengths[$gregorianMonth];
        }

        return [$gregorianYear, $gregorianMonth, $gregorianDay];
    }

    private static function isGregorianLeapYear(int $year): bool
    {
        return $year % 4 === 0 && ($year % 100 !== 0 || $year % 400 === 0);
    }
}
