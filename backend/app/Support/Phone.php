<?php

namespace App\Support;

/**
 * Phone numbers are kept in one form so "024 123 4567", "+233 24 123 4567"
 * and "233241234567" all match the same account: Ghana numbers become
 * 0XXXXXXXXX; other numbers keep their digits (with a leading +).
 */
final class Phone
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $plus = str_starts_with(trim($value), '+') || str_starts_with(trim($value), '00');
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (str_starts_with($digits, '233') && strlen($digits) === 12) {
            return '0'.substr($digits, 3);
        }
        if (strlen($digits) === 9 && ! $plus) {
            $digits = '0'.$digits; // "24 123 4567" without the leading 0
        }
        if (strlen($digits) < 9 || strlen($digits) > 15) {
            return null;
        }

        return ($plus && ! str_starts_with($digits, '0') ? '+' : '').$digits;
    }

    public static function isValid(?string $value): bool
    {
        return self::normalize($value) !== null;
    }
}
