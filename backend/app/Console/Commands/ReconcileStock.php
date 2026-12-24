<?php

namespace App\Console\Commands;

use App\Services\StockLedger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Nightly check: every product's cached stock_on_hand must equal the sum of
 * its ledger movements. Mismatches are reported and logged as an alert; they
 * are never "fixed" silently.
 */
class ReconcileStock extends Command
{
    protected $signature = 'shopstock:reconcile-stock';

    protected $description = 'Compare cached stock with the stock ledger and alert on any mismatch';

    public function handle(StockLedger $ledger): int
    {
        $mismatches = $ledger->mismatches();

        if ($mismatches === []) {
            $this->info('Stock reconciles: every product matches the ledger.');

            return self::SUCCESS;
        }

        Log::critical('Stock reconciliation mismatch', ['products' => $mismatches]);
        $this->error(count($mismatches).' product(s) do not match the ledger:');
        $this->table(['Product', 'Name', 'Cached', 'Ledger'], array_map(fn ($m) => array_values($m), $mismatches));

        return self::FAILURE;
    }
}
