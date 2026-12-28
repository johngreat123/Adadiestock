<?php

namespace App\Support;

/**
 * Phone numbers are Ghana numbers: exactly 10 digits, starting 02, 03 or 05
 * (024 123 4567). "+233 24 123 4567", "233241234567" and "24 123 4567" are
 * the same number and are kept as 0241234567, so every way of typing it
 * matches the same account. Anything else (too short, too long, 0000…,
 * foreign) is not a valid number.
 */
final class Phone
{
    public const MESSAGE = 'Enter a Ghana phone number: 10 digits starting with 0, e.g. 024 123 4567.';

    public static function normalize(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        // Only digits, spaces, dashes, dots, brackets and one leading +.
        if (! preg_match('/^\+?[\d\s().-]+$/', trim($value))) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (str_starts_with($digits, '00233')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '233') && strlen($digits) === 12) {
            $digits = '0'.substr($digits, 3);
        } elseif (strlen($digits) === 9 && preg_match('/^[235]/', $digits)) {
            $digits = '0'.$digits; // "24 123 4567" without the leading 0
        }

        return preg_match('/^0[235]\d{8}$/', $digits) ? $digits : null;
    }

    public static function isValid(?string $value): bool
    {
        return self::normalize($value) !== null;
    }

    /** Validation rule: a Ghana phone number (empty passes; add "required" for that). */
    public static function rule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (filled($value) && ! self::isValid(is_string($value) ? $value : null)) {
                $fail(self::MESSAGE);
            }
        };
    }
}
