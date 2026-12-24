<?php

namespace App\Support;

/**
 * The one pricing rule, used for sales, stock value and receipts.
 *
 *   quantity is always in pieces.
 *   boxes = floor(qty / pieces_per_box), loose = qty mod pieces_per_box
 *   - box price set:   boxes × box_price + loose × piece_price
 *   - no box price:    qty × piece_price
 *
 * Exact decimal maths (bcmath), never floats. The frontend mirrors this rule
 * for its live preview; the server's figure is always the one recorded.
 */
final class Pricing
{
    public static function lineTotal(string $piecePrice, ?string $boxPrice, int $perBox, int $qty): string
    {
        $perBox = max(1, $perBox);
        if ($boxPrice === null || $perBox === 1) {
            return bcmul($piecePrice, (string) $qty, 2);
        }

        $boxes = intdiv($qty, $perBox);
        $loose = $qty % $perBox;

        return bcadd(bcmul($boxPrice, (string) $boxes, 2), bcmul($piecePrice, (string) $loose, 2), 2);
    }

    /**
     * @return array{boxes: int, loose: int}
     */
    public static function split(int $qty, int $perBox): array
    {
        $perBox = max(1, $perBox);

        return ['boxes' => intdiv($qty, $perBox), 'loose' => $qty % $perBox];
    }

    /** Round half up to 2 dp (inputs ≥ 0). */
    public static function round2(string $value): string
    {
        return bcadd($value, '0.005', 2);
    }
}
