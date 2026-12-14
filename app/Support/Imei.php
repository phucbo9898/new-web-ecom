<?php

namespace App\Support;

/** IMEI helpers. An IMEI is 15 digits whose last digit is a Luhn check digit. */
final class Imei
{
    public static function looksLikeImei(string $value): bool
    {
        return (bool) preg_match('/^\d{15}$/', $value);
    }

    public static function isValid(string $value): bool
    {
        return self::looksLikeImei($value) && self::luhnSum($value) % 10 === 0;
    }

    /** Appends the Luhn check digit to 14 digits (used to make valid demo IMEIs). */
    public static function withCheckDigit(string $fourteenDigits): string
    {
        if (! preg_match('/^\d{14}$/', $fourteenDigits)) {
            throw new \InvalidArgumentException('An IMEI body is 14 digits.');
        }

        return $fourteenDigits.((10 - self::luhnSum($fourteenDigits.'0') % 10) % 10);
    }

    private static function luhnSum(string $digits): int
    {
        $sum = 0;
        foreach (str_split(strrev($digits)) as $i => $digit) {
            $digit = (int) $digit;
            if ($i % 2 === 1) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }
            $sum += $digit;
        }

        return $sum;
    }
}
