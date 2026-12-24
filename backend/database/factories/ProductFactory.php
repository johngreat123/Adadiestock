<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'brand' => fake()->company(),
            'size' => fake()->randomElement(['250 ml', '500 ml', '400 g', 'Pack of 6']),
            'unit' => 'piece',
            'sku' => 'SKU-'.fake()->unique()->numerify('######'),
            'barcode' => null,
            'selling_price' => '50.00',
            'cost_price' => '30.00',
            'reorder_level' => 5,
            'is_active' => true,
            'created_by' => User::factory()->role(Role::Seller),
        ];
    }
}
