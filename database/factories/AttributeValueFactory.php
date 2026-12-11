<?php

namespace Database\Factories;

use App\Models\Attribute;
use App\Models\AttributeValue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttributeValue>
 */
class AttributeValueFactory extends Factory
{
    public function definition(): array
    {
        $value = fake()->unique()->numerify('Option ###');

        return [
            'attribute_id' => Attribute::factory(),
            'value' => ['vi' => $value, 'en' => $value],
        ];
    }
}
