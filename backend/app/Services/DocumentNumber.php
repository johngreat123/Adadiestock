<?php

namespace App\Services;

use App\Support\CurrentShop;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free, unique document numbers (RCT-2026-000001, GRN-2026-0001, SKU
 * counters). The sequence row is locked FOR UPDATE, so it must be called
 * inside the caller's transaction: if that transaction rolls back, the
 * number is released too and no gap appears.
 */
class DocumentNumber
{
    public function next(string $name, ?int $year = null): int
    {
        $year ??= 0;
        // Each shop counts its own numbers (its first sale is RCT-…-000001).
        $key = ['shop_id' => (int) (CurrentShop::id() ?? 0), 'name' => $name, 'year' => $year];

        DB::table('document_sequences')->insertOrIgnore($key + ['next_value' => 1]);

        $value = (int) DB::table('document_sequences')
            ->where($key)
            ->lockForUpdate()
            ->value('next_value');

        DB::table('document_sequences')
            ->where($key)
            ->update(['next_value' => $value + 1]);

        return $value;
    }

    public function receipt(): string
    {
        $year = (int) now()->format('Y');

        return sprintf('RCT-%d-%06d', $year, $this->next('receipt', $year));
    }

    public function goodsReceipt(): string
    {
        $year = (int) now()->format('Y');

        return sprintf('GRN-%d-%04d', $year, $this->next('goods_receipt', $year));
    }

    public function lease(): string
    {
        $year = (int) now()->format('Y');

        return sprintf('CRD-%d-%04d', $year, $this->next('lease', $year));
    }
}
