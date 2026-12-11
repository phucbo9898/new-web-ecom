<?php

namespace Database\Seeders;

use App\Models\Banner;
use Illuminate\Database\Seeder;

/** Banners without images; upload images from the admin later. */
class BannerSeeder extends Seeder
{
    public function run(): void
    {
        Banner::create([
            'title' => ['vi' => 'iPhone 16 Pro Max – Giá tốt nhất', 'en' => 'iPhone 16 Pro Max – Best price'],
            'subtitle' => ['vi' => 'Trả góp 0%, thu cũ đổi mới', 'en' => '0% installment, trade-in available'],
            'link' => '/',
            'position' => 'home_slider',
            'sort_order' => 1,
        ]);

        Banner::create([
            'title' => ['vi' => 'Laptop gaming giảm đến 5 triệu', 'en' => 'Gaming laptops up to 5M off'],
            'link' => '/',
            'position' => 'home_slider',
            'sort_order' => 2,
        ]);
    }
}
