<?php

use App\Enums\Role;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\UploadedFile;

function csvFile(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('products.csv', $content);
}

it('serves a CSV template', function () {
    actingAsRole(Role::Seller);

    $response = $this->get('/api/v1/products/import/template')->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv')
        ->and($response->getContent())->toStartWith('name,brand,category,size,unit,barcode,pieces_per_box,selling_price,box_price');
});

it('previews rows with row-level errors and imports only valid rows on confirm', function () {
    actingAsRole(Role::Seller);
    Category::factory()->create(['name' => 'Toiletries']);
    Product::factory()->create(['barcode' => '999']);

    $csv = "name,brand,category,size,unit,barcode,pieces_per_box,selling_price,box_price,cost_price,reorder_level\n"
        ."Irish Spring Original,Irish Spring,Toiletries,Pack of 6,pack,123,10,75.00,700.00,45.00,10\n"
        ."Bad Price Soap,,Toiletries,,,,,12.345,,,\n"
        ."Unknown Cat,,Snacks,,,,,5,,,\n"
        ."Dup Barcode,,toiletries,,,999,,5,,,\n"
        ."Box Without Size,,Toiletries,,,,1,5,40,,\n"
        ."\n";

    $preview = $this->post('/api/v1/products/import/preview', ['file' => csvFile($csv)], ['Accept' => 'application/json'])->assertOk()->json('data');

    expect($preview['valid'])->toBe(1)->and($preview['invalid'])->toBe(4)
        ->and($preview['rows'][1]['errors'])->not->toBeEmpty()
        ->and($preview['rows'][2]['errors'])->toContain('Unknown category "Snacks".')
        ->and($preview['rows'][3]['errors'])->toContain('Another product already uses this barcode.')
        ->and($preview['rows'][4]['errors'])->toContain('A box price needs pieces_per_box of 2 or more.')
        ->and($preview['rows'][0])->not->toHaveKey('data');
    expect(Product::query()->count())->toBe(1); // nothing imported yet

    $this->postJson('/api/v1/products/import/confirm', ['token' => $preview['token']])
        ->assertOk()->assertJsonPath('data.imported', 1)->assertJsonPath('data.skipped', 4);

    $imported = Product::query()->where('name', 'Irish Spring Original')->sole();
    expect($imported->stock_on_hand)->toBe(0)->and($imported->barcode)->toBe('123')->and($imported->sku)->toStartWith('TOI-IRI-')
        ->and($imported->units_per_box)->toBe(10)->and($imported->box_price)->toBe('700.00');

    expectApiError($this->postJson('/api/v1/products/import/confirm', ['token' => $preview['token']]), 410, 'IMPORT_EXPIRED');
});

it('rejects a file without the required columns', function () {
    actingAsRole(Role::Seller);

    expectApiError($this->post('/api/v1/products/import/preview', ['file' => csvFile("foo,bar\n1,2\n")], ['Accept' => 'application/json']), 422, 'IMPORT_INVALID');
});

it('does not let another user confirm someone else\'s preview', function () {
    actingAsRole(Role::Seller);
    Category::factory()->create(['name' => 'Toiletries']);
    $token = $this->post('/api/v1/products/import/preview', ['file' => csvFile("name,category,selling_price\nSoap,Toiletries,5\n")], ['Accept' => 'application/json'])->json('data.token');

    actingAsRole(Role::Seller);
    expectApiError($this->postJson('/api/v1/products/import/confirm', ['token' => $token]), 410, 'IMPORT_EXPIRED');
});

