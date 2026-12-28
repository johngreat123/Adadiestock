<?php

use App\Enums\Role;
use App\Models\Category;
use App\Models\Shop;
use App\Models\User;
use App\Support\CurrentShop;

beforeEach(fn () => config(['shopstock.shops.starter_categories' => true]));

function shopCategoryNames(Shop $shop): array
{
    return Category::query()->withoutGlobalScope('shop')->where('shop_id', $shop->id)->orderBy('sort_order')->pluck('name')->all();
}

it('starts every new shop with the developer\'s ready-made categories', function () {
    $dev = actingAsRole(Role::Developer);
    $this->putJson('/api/v1/system/categories', ['items' => [
        ['name' => 'Drinks', 'icon' => '🧃', 'colour' => 'tangerine'],
        ['name' => ' Sobolo  & juices ', 'icon' => '🥤'],
        ['name' => 'drinks'], // same name, any case: kept once
    ]])->assertOk()->assertJsonCount(2, 'data.items')->assertJsonPath('data.items.1.name', 'Sobolo & juices');

    $owner = User::factory()->role(Role::Seller)->create();
    $shop = Shop::query()->create(['name' => 'Ama Drinks', 'owner_id' => $owner->id]);
    expect(shopCategoryNames($shop))->toBe(['Drinks', 'Sobolo & juices'])
        ->and(CurrentShop::id())->toBeNull(); // the request's own shop is put back
});

it('adds a category to every shop that does not have it, without touching the rest', function () {
    $a = Shop::query()->create(['name' => 'A', 'owner_id' => User::factory()->role(Role::Seller)->create()->id]);
    $b = Shop::query()->create(['name' => 'B', 'owner_id' => User::factory()->role(Role::Seller)->create()->id]);
    CurrentShop::set($b->id);
    Category::factory()->create(['name' => 'Fabrics']);
    CurrentShop::set(null);
    actingAsRole(Role::Developer);

    $this->postJson('/api/v1/system/categories/push', ['name' => 'fabrics', 'icon' => '👗'])->assertOk()->assertJsonPath('data.added_to', 1);
    expect(shopCategoryNames($a))->toContain('fabrics')
        ->and(collect(shopCategoryNames($b))->filter(fn ($n) => strcasecmp($n, 'fabrics') === 0)->count())->toBe(1);

    // Again: nobody gets a second copy.
    $this->postJson('/api/v1/system/categories/push', ['name' => 'Fabrics'])->assertOk()->assertJsonPath('data.added_to', 0);
});

it('suggests to a shop owner the ready-made categories they do not have yet', function () {
    $owner = actingAsRole(Role::Seller); // its shop got the full list
    Category::query()->where('name', 'Drinks')->delete();

    $this->getJson('/api/v1/categories/suggestions')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Drinks');
    $this->postJson('/api/v1/categories', ['name' => 'Drinks', 'icon' => '🧃'])->assertCreated();
    $this->getJson('/api/v1/categories/suggestions')->assertOk()->assertJsonCount(0, 'data');
});

it('keeps the list for every shop to the developer', function () {
    actingAsRole(Role::Seller);
    $this->getJson('/api/v1/system/categories')->assertForbidden();
    $this->postJson('/api/v1/system/categories/push', ['name' => 'Drinks'])->assertForbidden();
});
