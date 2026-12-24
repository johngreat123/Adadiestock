<?php

use App\Enums\Role;
use App\Models\Product;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\SecurityCheck;
use Illuminate\Support\Facades\DB;

it('shows the developer the support status', function () {
    User::factory()->seller()->create(['name' => 'Ama']);
    actingAsRole(Role::Developer);

    $data = $this->getJson('/api/v1/system/status')->assertOk()->json('data');

    expect(collect($data['owners'])->pluck('name')->all())->toBe(['Ama'])
        ->and($data['stock_mismatches'])->toBe(0)
        ->and(collect($data['checks'])->pluck('key'))->toContain('debug', 'backup_key', 'demo_password');
});

it('keeps the support screen from the owner', function () {
    actingAsRole(Role::Seller);

    expectApiError($this->getJson('/api/v1/system/status'), 403, 'FORBIDDEN');
    expectApiError($this->postJson('/api/v1/system/audit-check'), 403, 'FORBIDDEN');
    expectApiError($this->postJson('/api/v1/system/backups'), 403, 'FORBIDDEN');
});

it('checks the activity log on demand and reports a forged entry', function () {
    $dev = actingAsRole(Role::Developer);
    app(ActivityLogger::class)->log('test.first', $dev, actor: $dev);

    $this->postJson('/api/v1/system/audit-check')->assertOk()->assertJsonPath('data.ok', true);

    $forged = DB::table('activity_logs')->insertGetId([
        'user_id' => $dev->id, 'action' => 'sale.created', 'prev_hash' => str_repeat('0', 64),
        'hash' => hash('sha256', 'forged'), 'created_at' => now(),
    ]);
    $this->postJson('/api/v1/system/audit-check')->assertOk()
        ->assertJsonPath('data.ok', false)->assertJsonPath('data.broken_at', $forged);
    $this->artisan('shopstock:verify-audit')->assertFailed();
});

it('fails the go-live check while the demo password or debug mode is in use', function () {
    User::factory()->seller()->create(['password' => config('shopstock.demo_password')]);
    config(['app.debug' => true]);

    $checks = collect(app(SecurityCheck::class)->run())->keyBy('key');

    expect($checks['demo_password']['ok'])->toBeFalse()
        ->and($checks['debug']['ok'])->toBeFalse()
        ->and($checks['token_expiry']['ok'])->toBeTrue();
    $this->artisan('shopstock:security-check')->assertFailed();
});

it('downloads the stock list and sales report as PDF', function () {
    actingAsRole(Role::Seller);
    $p = Product::factory()->create(['name' => 'Roll-on', 'size' => null, 'units_per_box' => 10, 'box_price' => '45.00', 'selling_price' => '5.00']);
    $this->postJson('/api/v1/goods-receipts', ['items' => [['product_id' => $p->id, 'quantity' => 25]]])->assertCreated();

    $stock = $this->get('/api/v1/reports/stock/pdf')->assertOk();
    expect($stock->headers->get('content-type'))->toBe('application/pdf')
        ->and($stock->headers->get('content-disposition'))->toContain('stock-')
        ->and(substr($stock->getContent(), 0, 4))->toBe('%PDF');

    $sales = $this->get('/api/v1/reports/sales/pdf?from=2026-12-01&to=2026-12-23')->assertOk();
    expect(substr($sales->getContent(), 0, 4))->toBe('%PDF')
        ->and($sales->headers->get('content-disposition'))->toContain('sales-2026-12-01-to-2026-12-23.pdf');
});

it('sends strict security headers on API responses', function () {
    $this->getJson('/api/v1/health')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'")
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('allows only the configured app origin to call the API', function () {
    $this->withHeaders(['Origin' => 'https://evil.example', 'Access-Control-Request-Method' => 'GET'])
        ->options('/api/v1/health')
        ->assertHeaderMissing('Access-Control-Allow-Origin');
    $this->withHeaders(['Origin' => 'http://localhost:5173', 'Access-Control-Request-Method' => 'GET'])
        ->options('/api/v1/health')
        ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
});

it('reports the database as up to date when there is nothing to apply', function () {
    actingAsRole(Role::Developer);

    $this->getJson('/api/v1/system/status')->assertJsonPath('data.pending_updates', 0);
    $this->postJson('/api/v1/system/migrate')->assertOk()->assertJsonPath('data.ran', []);
    actingAsRole(Role::Seller);
    expectApiError($this->postJson('/api/v1/system/migrate'), 403, 'FORBIDDEN');
});
