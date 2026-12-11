<?php

namespace Database\Factories;

use App\Enums\ProductStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Model '.fake()->unique()->bothify('??-###');

        return [
            'category_id' => Category::factory(),
            'brand_id' => Brand::factory(),
            'name' => ['vi' => $name, 'en' => $name],
            'slug' => ['vi' => Str::slug($name), 'en' => Str::slug($name)],
            'status' => ProductStatus::Active,
            'track_serial' => false,
            'warranty_months' => 12,
        ];
    }

    /** Adds one default variant (most tests need something purchasable). */
    public function withVariant(int $price = 10_000_000, int $stock = 10): static
    {
        return $this->has(ProductVariant::factory()->state(['price' => $price, 'stock' => $stock, 'is_default' => true]), 'variants');
    }
}
