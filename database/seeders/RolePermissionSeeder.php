<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Staff roles for the `admin` guard. "Super Admin" bypasses all checks via Gate::before (AppServiceProvider). */
class RolePermissionSeeder extends Seeder
{
    public const PERMISSIONS = [
        'dashboard.view',
        'catalog.manage',     // categories, brands, attributes, products, variants
        'inventory.manage',   // stock and IMEI/serials
        'orders.view',
        'orders.manage',      // change status, cancel, refund
        'customers.manage',
        'coupons.manage',
        'reviews.manage',
        'banners.manage',
        'reports.export',
        'settings.manage',
        'admins.manage',      // staff accounts and roles
    ];

    public const ROLES = [
        'Super Admin' => [],
        'Warehouse Staff' => ['dashboard.view', 'catalog.manage', 'inventory.manage', 'orders.view', 'orders.manage'],
        'Customer Support' => ['dashboard.view', 'orders.view', 'orders.manage', 'customers.manage', 'reviews.manage'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'admin');
        }

        foreach (self::ROLES as $role => $permissions) {
            Role::findOrCreate($role, 'admin')->syncPermissions($permissions);
        }
    }
}
