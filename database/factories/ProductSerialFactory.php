<?php

namespace Database\Factories;

use App\Enums\SerialStatus;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductSerial>
 */
class ProductSerialFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_variant_id' => ProductVariant::factory(),
            'serial_number' => fake()->unique()->numerify('35#############'),
            'status' => SerialStatus::InStock,
        ];
    }

    public function sold(): static
    {
        return $this->state(['status' => SerialStatus::Sold, 'sold_at' => now()]);
    }
}
