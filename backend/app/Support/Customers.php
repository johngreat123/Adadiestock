<?php

namespace App\Support;

/** One customer = same phone number (or, without a phone, the same name). */
final class Customers
{
    /** "+233 24 411 1222", "0244111222" and "233244111222" are the same number. */
    public static function phone(?string $phone): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($d, '233') && strlen($d) >= 12) {
            $d = '0'.substr($d, 3);
        }

        return $d === '' ? null : $d;
    }

    public static function name(?string $name): ?string
    {
        $n = trim(preg_replace('/\s+/', ' ', (string) $name) ?? '');

        return $n === '' ? null : mb_substr($n, 0, 120);
    }

    /** The key that groups one customer's purchases. */
    public static function key(?string $name, ?string $phone): ?string
    {
        $p = self::phone($phone);
        if ($p !== null) {
            return 'p:'.$p;
        }
        $n = self::name($name);

        return $n === null ? null : 'n:'.mb_strtolower($n);
    }
}
