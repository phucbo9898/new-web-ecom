<?php

namespace Database\Seeders;

use App\Enums\CouponType;
use App\Models\Coupon;
use Illuminate\Database\Seeder;

class CouponSeeder extends Seeder
{
    public function run(): void
    {
        Coupon::create([
            'code' => 'WELCOME10',
            'description' => ['vi' => 'Giảm 10% tối đa 500.000₫ cho đơn từ 2.000.000₫', 'en' => '10% off (max 500,000₫) on orders from 2,000,000₫'],
            'type' => CouponType::Percent,
            'value' => 10,
            'max_discount' => 500_000,
            'min_order_amount' => 2_000_000,
            'usage_limit_per_user' => 1,
            'expires_at' => now()->addMonths(3),
        ]);

        Coupon::create([
            'code' => 'GIAM200K',
            'description' => ['vi' => 'Giảm 200.000₫ cho đơn từ 10.000.000₫', 'en' => '200,000₫ off on orders from 10,000,000₫'],
            'type' => CouponType::Fixed,
            'value' => 200_000,
            'min_order_amount' => 10_000_000,
            'usage_limit' => 100,
            'expires_at' => now()->addMonth(),
        ]);
    }
}
