<?php

namespace Database\Factories;

use App\Enums\AttributeType;
use App\Models\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attribute>
 */
class AttributeFactory extends Factory
{
    public function definition(): array
    {
        $code = 'spec_'.fake()->unique()->numerify('###');

        return [
            'code' => $code,
            'name' => ['vi' => 'Thông số '.$code, 'en' => 'Spec '.$code],
            'type' => AttributeType::Select,
            'is_filterable' => false,
        ];
    }
}
