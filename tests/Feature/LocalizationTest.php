<?php

use App\Models\Category;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SettingSeeder;

beforeEach(fn () => $this->seed([SettingSeeder::class, CatalogSeeder::class]));

it('serves the home page in Vietnamese without a URL prefix', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('<html lang="vi">', false)
        ->assertSee('Sản phẩm nổi bật')
        ->assertSee('Điện thoại');
});

it('serves the home page in English under /en, with translated content', function () {
    $this->get('/en')
        ->assertOk()
        ->assertSee('<html lang="en">', false)
        ->assertSee('Featured products')
        ->assertSee('Phones')
        ->assertDontSee('Sản phẩm nổi bật');
});

it('generates links for the current locale from plain route names', function () {
    $this->get('/en')
        ->assertSee('href="'.url('/en/login').'"', false)
        ->assertSee('href="'.url('/en/register').'"', false);

    $this->get('/')
        ->assertSee('href="'.url('/login').'"', false);
});

it('outputs hreflang alternates and language switcher links', function () {
    $this->get('/en/login')
        ->assertSee('<link rel="alternate" hreflang="vi" href="'.url('/login').'">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url('/en/login').'">', false);
});

it('redirects guests to the login page of their language', function () {
    $this->get('/en/account')->assertRedirect('/en/login');
    $this->get('/account')->assertRedirect('/login');
});

it('remembers the language on the customer profile for emails', function () {
    $user = User::factory()->create(['locale' => 'vi']);

    $this->actingAs($user)->get('/en/account')->assertOk()->assertSee('My account');

    expect($user->fresh()->locale)->toBe('en');
});

it('falls back to Vietnamese content when the English translation is missing', function () {
    $category = Category::first();
    $category->setTranslation('name', 'en', '')->save();
    $category->forgetTranslation('name', 'en');
    $category->save();

    app()->setLocale('en');

    expect($category->fresh()->name)->toBe($category->getTranslation('name', 'vi'));
});
