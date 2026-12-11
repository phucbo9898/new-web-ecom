<?php

use App\Models\Admin;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(fn () => $this->seed(RolePermissionSeeder::class));

it('redirects guests to the admin login page', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('lets active staff log in and see the dashboard', function () {
    $admin = Admin::factory()->create(['email' => 'staff@example.com'])->assignRole('Warehouse Staff');

    $this->post('/admin/login', ['email' => 'staff@example.com', 'password' => 'password'])
        ->assertRedirect('/admin');

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->get('/admin')->assertOk()->assertSee('Tổng quan');
    expect($admin->fresh()->last_login_at)->not->toBeNull();
});

it('rejects deactivated staff', function () {
    Admin::factory()->inactive()->create(['email' => 'old@example.com']);

    $this->post('/admin/login', ['email' => 'old@example.com', 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest('admin');
});

it('logs out staff deactivated during their session', function () {
    $admin = Admin::factory()->create()->assignRole('Super Admin');

    $this->actingAs($admin, 'admin');
    $admin->update(['is_active' => false]);

    $this->get('/admin')->assertRedirect('/admin/login');
    $this->assertGuest('admin');
});

it('does not let shop customers into the admin area', function () {
    $this->actingAs(User::factory()->create())
        ->get('/admin')
        ->assertRedirect('/admin/login');
});

it('does not log a staff member into the shop', function () {
    Admin::factory()->create(['email' => 'boss@example.com'])->assignRole('Super Admin');

    $this->post('/admin/login', ['email' => 'boss@example.com', 'password' => 'password']);
    $this->assertAuthenticated('admin');

    $this->get('/account')->assertRedirect('/login');
    $this->assertGuest('web');
});

it('forbids staff without the required permission', function () {
    $this->actingAs(Admin::factory()->create(), 'admin') // no role
        ->get('/admin')
        ->assertForbidden();
});

it('logs staff out of the admin without logging the customer out of the shop', function () {
    $user = User::factory()->create();
    $admin = Admin::factory()->create()->assignRole('Super Admin');

    $this->actingAs($user)->actingAs($admin, 'admin')
        ->post('/admin/logout')
        ->assertRedirect('/admin/login');

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($user, 'web');
});
