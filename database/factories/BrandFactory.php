<?php

namespace Database\Factories;

use App\Models\Brand;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Brand>
 */
class BrandFactory extends Factory
{
    public function definition(): array
    {
        // A unique number keeps slugs unique too ("Lư Ltd" and "Lu Ltd" slug the same).
        $name = fake()->company().' '.fake()->unique()->numberBetween(1, 999_999);

        return ['name' => $name, 'slug' => Str::slug($name), 'is_active' => true];
    }
}
