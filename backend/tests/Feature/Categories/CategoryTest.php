<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;

// --- Acceptance #7: only the seller can create, edit or archive categories ---

it('lets the owner create a category with a slug and the next sort position', function () {
    actingAsRole(Role::Seller);
    Category::factory()->create(['sort_order' => 4]);

    $this->postJson('/api/v1/categories', ['name' => '  Cosmetics   &  Skincare ', 'icon' => '🧴', 'colour' => 'sun'])
        ->assertCreated()
        ->assertJsonPath('data.name', 'Cosmetics & Skincare')
        ->assertJsonPath('data.slug', 'cosmetics-skincare')
        ->assertJsonPath('data.sort_order', 5)
        ->assertJsonPath('data.products_count', 0);

    expect(ActivityLog::query()->where('action', 'category.created')->exists())->toBeTrue();
});

it('lets the developer manage categories for support', function () {
    actingAsRole(Role::Developer);

    $this->postJson('/api/v1/categories', ['name' => 'Essentials'])->assertCreated();
});

it('rejects duplicate names regardless of case', function () {
    actingAsRole(Role::Seller);
    Category::factory()->create(['name' => 'Toiletries']);

    $this->postJson('/api/v1/categories', ['name' => 'TOILETRIES'])
        ->assertStatus(422)
        ->assertJsonPath('errors.name.0', 'A category with this name already exists.');
});

it('renames a category, regenerates the slug and logs old and new values', function () {
    actingAsRole(Role::Seller);
    $category = Category::factory()->create(['name' => 'Food', 'slug' => 'food']);

    $this->patchJson("/api/v1/categories/{$category->id}", ['name' => 'Food & Beverages'])
        ->assertOk()
        ->assertJsonPath('data.slug', 'food-beverages');

    $log = ActivityLog::query()->where('action', 'category.updated')->sole();
    expect($log->old_values['name'])->toBe('Food')->and($log->new_values['name'])->toBe('Food & Beverages');
});

it('deactivates and reactivates a category', function () {
    actingAsRole(Role::Seller);
    $category = Category::factory()->create();

    $this->patchJson("/api/v1/categories/{$category->id}", ['is_active' => false])->assertJsonPath('data.is_active', false);
    $this->patchJson("/api/v1/categories/{$category->id}", ['is_active' => true])->assertJsonPath('data.is_active', true);
});

// --- Acceptance #8: a category with products cannot be deleted ---

it('refuses to delete a category that has products', function () {
    actingAsRole(Role::Seller);
    $category = Category::factory()->create();
    Product::factory()->count(2)->create(['category_id' => $category->id]);

    $response = $this->deleteJson("/api/v1/categories/{$category->id}");

    expectApiError($response, 409, 'CATEGORY_HAS_PRODUCTS');
    $response->assertJsonPath('errors.products_count.0', '2');
    expect(Category::query()->whereKey($category->id)->exists())->toBeTrue();
});

it('counts archived products when blocking a delete', function () {
    actingAsRole(Role::Seller);
    $category = Category::factory()->create();
    Product::factory()->create(['category_id' => $category->id, 'is_active' => false]);

    expectApiError($this->deleteJson("/api/v1/categories/{$category->id}"), 409, 'CATEGORY_HAS_PRODUCTS');
});

it('deletes an empty category', function () {
    actingAsRole(Role::Seller);
    $category = Category::factory()->create();

    $this->deleteJson("/api/v1/categories/{$category->id}")->assertOk();
    expect(Category::query()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', 'category.deleted')->exists())->toBeTrue();
});

// --- Reorder ---

it('reorders categories', function () {
    actingAsRole(Role::Seller);
    [$a, $b, $c] = Category::factory()->count(3)->create()->all();

    $this->putJson('/api/v1/categories/reorder', ['ids' => [$c->id, $a->id, $b->id]])
        ->assertOk()
        ->assertJsonPath('data.0.id', $c->id)
        ->assertJsonPath('data.2.id', $b->id);
});

it('rejects a reorder list that is missing a category', function () {
    actingAsRole(Role::Seller);
    [$a, $b] = Category::factory()->count(3)->create()->all();

    expectApiError($this->putJson('/api/v1/categories/reorder', ['ids' => [$b->id, $a->id]]), 409, 'CATEGORY_LIST_CHANGED');
});

// --- Listing ---

it('shows the owner all categories with product counts', function () {
    actingAsRole(Role::Seller);
    $active = Category::factory()->create();
    Category::factory()->inactive()->create();
    Product::factory()->create(['category_id' => $active->id]);

    $data = $this->getJson('/api/v1/categories')->assertOk()->json('data');

    expect($data)->toHaveCount(2)->and(collect($data)->firstWhere('id', $active->id)['products_count'])->toBe(1);
});

