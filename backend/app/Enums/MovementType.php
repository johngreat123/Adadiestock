<?php

namespace App\Enums;

/**
 * Kinds of stock ledger entries. Sign convention: goods_in and return are
 * positive; sale, damage are negative; adjustment/reversal
 * may be either.
 */
enum MovementType: string
{
    case GoodsIn = 'goods_in';
    case Sale = 'sale';
    case Return = 'return';
    case Damage = 'damage';
    case Adjustment = 'adjustment';
    case Reversal = 'reversal';
}
