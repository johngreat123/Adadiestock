<?php

use App\Enums\MovementType;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\User;
use App\Services\StockLedger;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

function productPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Moisturising Lotion',
        'brand' => 'CeraVe',
        'category_id' => (Category::query()->where('name', 'Cosmetics & Skincare')->first()
            ?? Category::factory()->create(['name' => 'Cosmetics & Skincare']))->id,
        'size' => '473 ml',
        'unit' => 'bottle',
        'selling_price' => '180.00',
        'cost_price' => '120.50',
        'reorder_level' => 6,
    ], $overrides);
}

/** Put stock on a product through the ledger, as a goods receipt would. */
function giveStock(Product $product, int $qty): void
{
    DB::transaction(function () use ($product, $qty) {
        $ledger = app(StockLedger::class);
        $locked = $ledger->lockFor([$product->id])->first();
        $ledger->record($locked, $qty, MovementType::GoodsIn, $locked, User::query()->firstOrFail());
    });
}

// --- Create ---

it('adds one product in several sizes at once, each with its price and the stock in hand', function () {
    actingAsRole(Role::Seller);
    $drinks = Category::factory()->create(['name' => 'Drinks']);
    $r = $this->postJson('/api/v1/products/sizes', ['name' => ' Sobolo ', 'category_id' => $drinks->id, 'unit' => 'bottle', 'sizes' => [
        ['size' => 'Large', 'selling_price' => '3.00', 'opening_stock' => 40],
        ['size' => 'Small', 'selling_price' => '1.00', 'opening_stock' => 50, 'cost_price' => '0.60'],
        ['size' => 'Medium', 'selling_price' => '2.00'],
    ]])->assertCreated()->assertJsonCount(3, 'data');

    $made = Product::query()->where('name', 'Sobolo')->get()->keyBy('size');
    expect($made)->toHaveCount(3)
        ->and($made['Large']->stock_on_hand)->toBe(40)->and((string) $made['Large']->selling_price)->toBe('3.00')
        ->and($made['Small']->stock_on_hand)->toBe(50)->and((string) $made['Small']->cost_price)->toBe('0.60')
        ->and($made['Medium']->stock_on_hand)->toBe(0)
        ->and($made->pluck('unit')->unique()->all())->toBe(['bottle'])
        ->and($r->json('data.0.size'))->toBe('Large');

    // All or nothing: one size already there, so none of these is saved.
    expectApiError($this->postJson('/api/v1/products/sizes', ['name' => 'Sobolo', 'category_id' => $drinks->id, 'sizes' => [
        ['size' => '1 L', 'selling_price' => '6.00', 'opening_stock' => 5], ['size' => 'large', 'selling_price' => '3.50'],
    ]]), 422, 'POSSIBLE_DUPLICATE');
    expect(Product::query()->where('name', 'Sobolo')->count())->toBe(3);

    // The same size twice in one go.
    $this->postJson('/api/v1/products/sizes', ['name' => 'Juice', 'category_id' => $drinks->id, 'sizes' => [
        ['size' => 'Big', 'selling_price' => '5'], ['size' => 'big', 'selling_price' => '6'],
    ]])->assertStatus(422)->assertJsonValidationErrors('sizes.1.size');
});

it('sells one drink in two sizes, each with its own price, and by the sachet or cup', function () {
    actingAsRole(Role::Seller);
    $small = $this->postJson('/api/v1/products', productPayload(['name' => 'Sobolo', 'brand' => null, 'size' => 'Small', 'unit' => 'bottle', 'selling_price' => '5.00']))->assertCreated();
    // Same name, another size: no "already exists" question.
    $large = $this->postJson('/api/v1/products', productPayload(['name' => 'Sobolo', 'brand' => null, 'size' => 'Large', 'unit' => 'bottle', 'selling_price' => '10.00']))->assertCreated();
    expect($small->json('data.id'))->not->toBe($large->json('data.id'))
        ->and($large->json('data.selling_price'))->toBe('10.00');
    expectApiError($this->postJson('/api/v1/products', productPayload(['name' => 'Sobolo', 'brand' => null, 'size' => 'large', 'selling_price' => '9.00'])), 422, 'POSSIBLE_DUPLICATE');

    foreach (['sachet', 'cup', 'gallon'] as $unit) {
        $this->postJson('/api/v1/products', productPayload(['name' => "Water {$unit}", 'unit' => $unit]))->assertCreated()->assertJsonPath('data.unit', $unit);
    }
    $this->postJson('/api/v1/products', productPayload(['name' => 'Odd', 'unit' => 'barrel']))->assertStatus(422);
});

it('creates a product with an auto SKU and zero stock', function () {
    actingAsRole(Role::Seller);

    $response = $this->postJson('/api/v1/products', productPayload())->assertCreated();

    expect($response->json('data.sku'))->toMatch('/^COS-CER-\d{6}$/')
        ->and($response->json('data.stock_on_hand'))->toBe(0)
        ->and($response->json('data.stock_status'))->toBe('out_of_stock')
        ->and($response->json('data.selling_price'))->toBe('180.00')
        ->and($response->json('data.margin'))->toBe('59.50');
    expect(ActivityLog::query()->where('action', 'product.created')->exists())->toBeTrue();
});

it('ignores any stock sent with the product form', function () {
    actingAsRole(Role::Seller);

    $this->postJson('/api/v1/products', productPayload(['stock_on_hand' => 500]))
        ->assertCreated()
        ->assertJsonPath('data.stock_on_hand', 0);
});

it('warns about a likely duplicate and saves it when confirmed', function () {
    actingAsRole(Role::Seller);
    $payload = productPayload();
    $this->postJson('/api/v1/products', $payload)->assertCreated();

    expectApiError($this->postJson('/api/v1/products', [...$payload, 'name' => 'moisturising LOTION']), 422, 'POSSIBLE_DUPLICATE');

    $this->postJson('/api/v1/products', [...$payload, 'confirm_duplicate' => true])->assertCreated();
});

it('validates prices as money with at most two decimals', function () {
    actingAsRole(Role::Seller);

    $this->postJson('/api/v1/products', productPayload(['selling_price' => '12.345']))
        ->assertStatus(422)->assertJsonValidationErrors('selling_price');
    $this->postJson('/api/v1/products', productPayload(['selling_price' => -1]))
        ->assertStatus(422)->assertJsonValidationErrors('selling_price');
});

// --- Acceptance #10: barcode and SKU are unique ---

it('rejects a barcode or SKU that another product already uses', function () {
    actingAsRole(Role::Seller);
    Product::factory()->create(['sku' => 'COS-CER-000001', 'barcode' => '3337875597180']);

    $this->postJson('/api/v1/products', productPayload(['barcode' => '3337875597180']))
        ->assertStatus(422)->assertJsonPath('errors.barcode.0', 'Another product already uses this barcode.');
    $this->postJson('/api/v1/products', productPayload(['sku' => 'cos-cer-000001']))
        ->assertStatus(422)->assertJsonPath('errors.sku.0', 'Another product already uses this SKU.');
});

it('enforces barcode and SKU uniqueness in the database too', function () {
    actingAsRole(Role::Seller); // within one shop
    $a = Product::factory()->create(['barcode' => '111']);

    expect(fn () => Product::factory()->create(['barcode' => '111']))->toThrow(UniqueConstraintViolationException::class);
    expect(fn () => Product::factory()->create(['sku' => $a->sku]))->toThrow(UniqueConstraintViolationException::class);
});

// --- Acceptance #6: price changes go to price history and the audit log ---

it('records every price change in price history and the audit log', function () {
    $owner = actingAsRole(Role::Seller);
    $product = Product::factory()->create(['selling_price' => '50.00', 'cost_price' => '30.00']);

    $this->patchJson("/api/v1/products/{$product->id}", ['selling_price' => '55.00', 'cost_price' => '32.00'])->assertOk();
    $this->patchJson("/api/v1/products/{$product->id}", ['selling_price' => '55.00'])->assertOk(); // unchanged: no new row

    $history = ProductPriceHistory::query()->where('product_id', $product->id)->get()->sortBy('field')->values();
    expect($history)->toHaveCount(2)
        ->and($history[0]->field)->toBe('cost_price')
        ->and($history[0]->old_price)->toBe('30.00')->and($history[0]->new_price)->toBe('32.00')
        ->and($history[1]->field)->toBe('selling_price')
        ->and($history[1]->old_price)->toBe('50.00')->and($history[1]->new_price)->toBe('55.00')
        ->and($history[1]->changed_by)->toBe($owner->id);

    $logs = ActivityLog::query()->where('action', 'product.price_changed')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs->pluck('new_values')->all())->toContain(['selling_price' => '55.00'], ['cost_price' => '32.00']);

    $this->getJson("/api/v1/products/{$product->id}/price-history")->assertOk()->assertJsonCount(2, 'data');
});

it('keeps price history append-only', function () {
    actingAsRole(Role::Seller);
    $product = Product::factory()->create(['selling_price' => '50.00']);
    $this->patchJson("/api/v1/products/{$product->id}", ['selling_price' => '60.00']);

    expect(fn () => DB::table('product_price_history')->update(['new_price' => '1.00']))->toThrow(QueryException::class, 'append-only');
});

// --- Acceptance #9: archive, not delete, once there is history ---

it('archives a product with stock movements but refuses to delete it', function () {
    actingAsRole(Role::Seller);
    $product = Product::factory()->create();
    giveStock($product, 3);

    expectApiError($this->deleteJson("/api/v1/products/{$product->id}"), 409, 'PRODUCT_HAS_HISTORY');

    $this->postJson("/api/v1/products/{$product->id}/archive")->assertOk()->assertJsonPath('data.is_archived', true);
    expect(Product::query()->whereKey($product->id)->exists())->toBeTrue();

    $this->postJson("/api/v1/products/{$product->id}/restore")->assertOk()->assertJsonPath('data.is_archived', false);
});

it('deletes a product that has no history at all', function () {
    actingAsRole(Role::Seller);
    $product = Product::factory()->create();

    $this->deleteJson("/api/v1/products/{$product->id}")->assertOk();
    expect(Product::query()->count())->toBe(0);
});

it('hides archived products from the default list', function () {
    actingAsRole(Role::Seller);
    $live = Product::factory()->create();
    Product::factory()->create(['archived_at' => now(), 'is_active' => false]);

    expect(collect($this->getJson('/api/v1/products')->json('data'))->pluck('id')->all())->toBe([$live->id]);
});

// --- Search, filters, lookup ---

it('searches by name and filters by category', function () {
    actingAsRole(Role::Seller);
    $soap = Category::factory()->create();
    Product::factory()->create(['name' => 'Irish Spring Original', 'category_id' => $soap->id]);
    Product::factory()->create(['name' => 'Milo Cereal']);

    expect($this->getJson('/api/v1/products?q=irish')->json('data.0.name'))->toBe('Irish Spring Original');
    expect($this->getJson('/api/v1/products?q=%25')->json('data'))->toBe([]); // % is literal, not a wildcard
    expect($this->getJson("/api/v1/products?category_id={$soap->id}")->json('meta.total'))->toBe(1);
});

it('lists only products in stock for selling', function () {
    actingAsRole(Role::Seller);
    $none = Product::factory()->create(['name' => 'Empty shelf']);
    $some = Product::factory()->create(['name' => 'On the shelf']);
    giveStock($some, 3);

    expect(collect($this->getJson('/api/v1/products?stock=available')->json('data'))->pluck('name')->all())->toBe(['On the shelf']);
});

it('finds a product by scanned barcode or typed SKU', function () {
    actingAsRole(Role::Seller);
    $product = Product::factory()->create(['barcode' => '5000204010321', 'sku' => 'TOI-SUR-000003']);

    $this->getJson('/api/v1/products/lookup?code=5000204010321')->assertOk()->assertJsonPath('data.id', $product->id);
    $this->getJson('/api/v1/products/lookup?code=toi-sur-000003')->assertOk()->assertJsonPath('data.id', $product->id);
    expectApiError($this->getJson('/api/v1/products/lookup?code=000'), 404, 'NOT_FOUND');
});

// --- Images ---

it('stores up to three photos as WebP on the private disk', function () {
    Storage::fake('local');
    actingAsRole(Role::Seller);
    $product = Product::factory()->create();

    foreach (range(1, 3) as $_) {
        $this->postJson("/api/v1/products/{$product->id}/images", ['image' => UploadedFile::fake()->image('p.jpg', 2400, 1600)])->assertCreated();
    }
    $response = $this->postJson("/api/v1/products/{$product->id}/images", ['image' => UploadedFile::fake()->image('p.jpg')]);

    expectApiError($response, 422, 'PRODUCT_IMAGE_LIMIT');
    $image = $product->images()->first();
    expect($image->path)->toEndWith('.webp');
    [$w] = getimagesizefromstring(Storage::disk('local')->get($image->path));
    expect($w)->toBe(1200);
});

it('rejects files that are not images', function () {
    Storage::fake('local');
    actingAsRole(Role::Seller);
    $product = Product::factory()->create();

    $this->postJson("/api/v1/products/{$product->id}/images", ['image' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php')])
        ->assertStatus(422)->assertJsonValidationErrors('image');
});
