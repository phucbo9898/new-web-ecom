<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        $vi = 'Danh mục '.fake()->unique()->numerify('###');
        $en = 'Category '.Str::after($vi, 'Danh mục ');

        return [
            'name' => ['vi' => $vi, 'en' => $en],
            'slug' => ['vi' => Str::slug($vi), 'en' => Str::slug($en)],
            'is_active' => true,
        ];
    }
}
