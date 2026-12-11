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
    $this->get('/admin')->assertOk()->assertSee('Dashboard');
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

it('shows the admin area in English, including validation messages', function () {
    $this->get('/admin/login')->assertOk()->assertSee('Sign in with your staff account.')->assertSee('<html lang="en">', false);

    $this->post('/admin/login', ['email' => '', 'password' => ''])
        ->assertSessionHasErrors(['email' => 'The email field is required.']);

    $this->post('/admin/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => 'These credentials do not match an active staff account.']);
});

it('keeps the customer\'s shop language when the same browser visits the admin', function () {
    $user = User::factory()->create(['locale' => 'vi']);
    $admin = Admin::factory()->create()->assignRole('Super Admin');

    $this->actingAs($user)->actingAs($admin, 'admin')
        ->withSession(['locale' => 'vi'])
        ->get('/admin')
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertSessionHas('locale', 'vi');

    expect($user->fresh()->locale)->toBe('vi');
    $this->get('/')->assertOk()->assertSee('<html lang="vi"', false);
});
