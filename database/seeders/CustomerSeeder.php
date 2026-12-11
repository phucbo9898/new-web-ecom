<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/** Demo customers — password: "password". */
class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $customer = User::factory()->create([
            'name' => 'Nguyễn Văn A',
            'email' => 'customer@techshop.test',
            'phone' => '0901234567',
        ]);

        $customer->addresses()->create([
            'recipient_name' => 'Nguyễn Văn A',
            'phone' => '0901234567',
            'province' => 'TP. Hồ Chí Minh',
            'district' => 'Quận 1',
            'ward' => 'Phường Bến Nghé',
            'address_line' => '123 Lê Lợi',
            'is_default' => true,
        ]);

        User::factory()->create([
            'name' => 'John Smith',
            'email' => 'customer.en@techshop.test',
            'locale' => 'en',
        ]);

        User::factory(10)->create();
    }
}
