<?php

namespace App\Support;

/** Vietnamese phone numbers: stored as 10 digits starting with 0 (e.g. 0901234567). */
final class Phone
{
    /** Drops spaces, dots, dashes and brackets; +84 / 84 become 0. Anything else is returned as typed. */
    public static function normalize(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $digits = preg_replace('/[\s.\-()]/', '', trim($value));

        return match (true) {
            str_starts_with($digits, '+84') => '0'.substr($digits, 3),
            str_starts_with($digits, '84') && strlen($digits) === 11 => '0'.substr($digits, 2),
            default => $digits,
        };
    }

    /** Mobile (03/05/07/08/09 + 8 digits) or landline (02 + 9 digits), after normalize(). */
    public static function isValid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^0(?:[35789]\d{8}|2\d{9})$/', $value) === 1;
    }
}
