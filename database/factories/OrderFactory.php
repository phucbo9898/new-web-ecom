<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;
use App\Support\Provinces;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A COD order without items (add them with ->has(OrderItem::factory()...) or use OrderService in tests
 * that need stock and serials to move).
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        $subtotal = fake()->numberBetween(1, 50) * 100_000;

        return [
            'code' => 'TS'.now()->format('ymd').Str::upper(Str::random(6)),
            'user_id' => User::factory(),
            'status' => OrderStatus::Pending,
            'payment_method' => PaymentMethod::Cod,
            'payment_status' => PaymentStatus::Unpaid,
            'subtotal' => $subtotal,
            'discount_amount' => 0,
            'shipping_fee' => 30_000,
            'total' => $subtotal + 30_000,
            'customer_email' => fake()->safeEmail(),
            'shipping_name' => fake()->name(),
            'shipping_phone' => '09'.fake()->numerify('########'),
            'shipping_province' => fake()->randomElement(Provinces::ALL),
            'shipping_ward' => 'Phường '.fake()->numberBetween(1, 20),
            'shipping_address_line' => fake()->numberBetween(1, 300).' Lê Lợi',
            'locale' => 'vi',
        ];
    }

    public function status(OrderStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
