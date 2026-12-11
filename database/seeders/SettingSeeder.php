<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'store_name' => 'Tech Shop',
            'store_email' => 'support@techshop.test',
            'store_phone' => '1900 0000',
            'store_address' => '123 Lê Lợi, Quận 1, TP. Hồ Chí Minh',
            'shipping_fee' => 30_000,                 // VND, flat fee
            'free_shipping_threshold' => 5_000_000,   // VND
            'low_stock_threshold' => 5,
            'online_payment_timeout_minutes' => 30,
        ];

        foreach ($settings as $key => $value) {
            Setting::set($key, $value);
        }
    }
}
