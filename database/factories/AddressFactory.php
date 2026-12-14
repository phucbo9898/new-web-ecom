<?php

namespace Database\Factories;

use App\Models\Address;
use App\Models\User;
use App\Support\Provinces;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Address>
 */
class AddressFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'recipient_name' => fake()->name(),
            'phone' => '09'.fake()->numerify('########'),
            'province' => fake()->randomElement(Provinces::ALL),
            'district' => null,
            'ward' => 'Phường '.fake()->numberBetween(1, 20),
            'address_line' => fake()->numberBetween(1, 300).' Lê Lợi',
            'is_default' => false,
        ];
    }
}
