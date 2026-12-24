<?php

use App\Enums\MovementType;
use App\Enums\Role;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\StockLedger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
| These tests start several real PHP processes that sell at the same instant.
| Data must be committed for the other processes to see it, so these tests do
| not use RefreshDatabase; they rebuild the test database before and after.
*/
pest()->extend(TestCase::class)->in(__DIR__);

beforeEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
    $this->seed(RolesAndPermissionsSeeder::class);
});

afterEach(function () {
    Artisan::call('migrate:fresh', ['--force' => true]);
});

/**
 * @return list<string> one output line per worker
 */
function raceSales(User $user, Product $product, int $workers, int $qty, ?string $sameKey = null): array
{
    $start = microtime(true) + 1.5; // time for every worker to boot
    $env = ['DB_CONNECTION' => config('database.default'), 'DB_DATABASE' => config('database.connections.'.config('database.default').'.database')];

    $results = Process::pool(function ($pool) use ($user, $product, $workers, $qty, $sameKey, $start, $env) {
        foreach (range(1, $workers) as $_) {
            $pool->path(base_path())->env($env)->command([
                PHP_BINARY, 'tests/Concurrency/sell-worker.php',
                (string) $user->id, (string) $product->id, (string) $qty,
                $sameKey ?? (string) Str::uuid(), sprintf('%.4F', $start),
            ]);
        }
    })->start()->wait();

    return $results->collect()->map(fn ($r) => trim($r->output().$r->errorOutput()))->values()->all();
}

function productWithStock(int $qty): Product
{
    $product = Product::factory()->create();
    DB::transaction(function () use ($product, $qty) {
        $ledger = app(StockLedger::class);
        $ledger->record($ledger->lockFor([$product->id])->first(), $qty, MovementType::GoodsIn, $product, User::query()->firstOrFail());
    });

    return $product->fresh();
}

// --- Acceptance #2: concurrent sales cannot oversell the last unit ---

it('sells the last unit exactly once when six tills try at the same moment', function () {
    $seller = User::factory()->role(Role::Seller)->create();
    $product = productWithStock(1);

    $outputs = raceSales($seller, $product, workers: 6, qty: 1);

    $ok = array_filter($outputs, fn ($o) => str_starts_with($o, 'OK'));
    $refused = array_filter($outputs, fn ($o) => $o === 'STOCK_INSUFFICIENT');

    expect($ok)->toHaveCount(1, implode(' | ', $outputs))
        ->and($refused)->toHaveCount(5)
        ->and($product->fresh()->stock_on_hand)->toBe(0)
        ->and(Sale::query()->count())->toBe(1)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
});

it('never oversells a larger quantity under contention', function () {
    $seller = User::factory()->role(Role::Seller)->create();
    $product = productWithStock(10);

    $outputs = raceSales($seller, $product, workers: 6, qty: 3); // 18 wanted, 10 available

    expect(array_filter($outputs, fn ($o) => str_starts_with($o, 'OK')))->toHaveCount(3, implode(' | ', $outputs))
        ->and($product->fresh()->stock_on_hand)->toBe(1)
        ->and(app(StockLedger::class)->mismatches())->toBe([]);
});

// --- Acceptance #3 under contention: same key from many retries = one sale ---

it('creates one sale when the same offline sale is synced by several processes at once', function () {
    $seller = User::factory()->role(Role::Seller)->create();
    $product = productWithStock(5);
    $key = (string) Str::uuid();

    $outputs = raceSales($seller, $product, workers: 5, qty: 2, sameKey: $key);

    $saleIds = collect($outputs)->map(fn ($o) => preg_match('/^OK (\d+)/', $o, $m) ? $m[1] : $o)->unique()->values()->all();
    expect($saleIds)->toHaveCount(1, implode(' | ', $outputs))
        ->and(Sale::query()->count())->toBe(1)
        ->and($product->fresh()->stock_on_hand)->toBe(3);
});
