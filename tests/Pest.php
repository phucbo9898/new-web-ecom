<?php

use App\Models\Admin;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** Staff with catalog.manage (Warehouse Staff). Needs RolePermissionSeeder to have run. */
function catalogStaff(): Admin
{
    return Admin::factory()->create()->assignRole('Warehouse Staff');
}

/**
 * A product the shop shows: active, with one default variant at $price (VND).
 * $attributes may set category_id, brand_id, name (a string is used for vi and en), sold_count...
 */
function shopProduct(array $attributes = [], int $price = 10_000_000, int $stock = 10, ?int $compareAt = null): Product
{
    if (is_string($attributes['name'] ?? null)) {
        $name = $attributes['name'];
        $attributes['name'] = ['vi' => $name, 'en' => $name];
        $attributes['slug'] ??= ['vi' => Str::slug($name), 'en' => Str::slug($name)];
    }

    return Product::factory()
        ->has(ProductVariant::factory()->state([
            'price' => $price, 'compare_at_price' => $compareAt, 'stock' => $stock, 'is_default' => true,
        ]), 'variants')
        ->create($attributes);
}

/** Names of the products a listing page shows, in order. */
function listedNames(TestResponse $response): array
{
    return $response->viewData('products')->map(fn (Product $p) => $p->getTranslation('name', 'vi'))->all();
}

/** Place a real COD order for $user through OrderService (stock and serials move as in checkout). */
function placeOrder(User $user, array $lines): Order
{
    $cart = Cart::query()->firstOrCreate(['user_id' => $user->id]);
    $cart->items()->delete();
    foreach ($lines as [$variant, $qty]) {
        $cart->items()->create(['product_variant_id' => $variant->id, 'quantity' => $qty]);
    }

    return app(OrderService::class)->placeCodOrder($cart, [
        'recipient_name' => 'Nguyễn Văn A', 'phone' => '0901234567', 'province' => 'TP. Hà Nội',
        'ward' => 'Phường Hoàn Kiếm', 'address_line' => '1 Tràng Tiền',
    ], $user->email, $user);
}
