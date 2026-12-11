<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;

/** Demo staff accounts — password: "password". Change them before going live. */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['Super Admin', 'admin@techshop.test', 'Quản trị viên'],
            ['Warehouse Staff', 'kho@techshop.test', 'Nhân viên kho'],
            ['Customer Support', 'cskh@techshop.test', 'Nhân viên CSKH'],
        ];

        foreach ($accounts as [$role, $email, $name]) {
            Admin::factory()
                ->create(['name' => $name, 'email' => $email])
                ->assignRole($role);
        }
    }
}
