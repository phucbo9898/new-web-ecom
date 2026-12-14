<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Shop\AddressController;
use App\Http\Controllers\Shop\CartController;
use App\Http\Controllers\Shop\CategoryController;
use App\Http\Controllers\Shop\CheckoutController;
use App\Http\Controllers\Shop\CompareController;
use App\Http\Controllers\Shop\HomeController;
use App\Http\Controllers\Shop\OrderController;
use App\Http\Controllers\Shop\ProductController;
use App\Http\Controllers\Shop\SetPasswordController;
use App\Http\Controllers\Shop\WarrantyController;
use Illuminate\Support\Facades\Route;

/*
| Shop routes. Required once per locale from routes/web.php ($locale is in scope).
| Use plain route names here; the locale prefix is added by the enclosing group.
*/

Route::get('/', HomeController::class)->name('home');
Route::get('products', [ProductController::class, 'index'])->name('products.index');
Route::get('search', [ProductController::class, 'search'])->name('search');
Route::get('product/{slug}', [ProductController::class, 'show'])->name('products.show');
Route::get('category/{slug}', [CategoryController::class, 'show'])->name('categories.show');

// Warranty lookup by IMEI/serial (?imei=).
Route::get('warranty', WarrantyController::class)->name('warranty');

// Product comparison (list kept in the session, guests included).
Route::get('compare', [CompareController::class, 'index'])->name('compare.index');
Route::delete('compare', [CompareController::class, 'clear'])->name('compare.clear');
Route::get('compare/suggestions', [CompareController::class, 'suggestions'])->name('compare.suggestions');
Route::post('compare/{product}', [CompareController::class, 'store'])->whereNumber('product')->name('compare.store');
Route::delete('compare/{product}', [CompareController::class, 'destroy'])->whereNumber('product')->name('compare.destroy');

// Cart (guests too; merged into the customer's cart on login).
Route::get('cart', [CartController::class, 'index'])->name('cart.index');
Route::delete('cart', [CartController::class, 'clear'])->name('cart.clear');
Route::post('cart/items', [CartController::class, 'store'])->name('cart.store');
Route::patch('cart/items/{item}', [CartController::class, 'update'])->whereNumber('item')->name('cart.update');
Route::delete('cart/items/{item}', [CartController::class, 'destroy'])->whereNumber('item')->name('cart.destroy');

// Checkout (COD), guests too. The thank-you page opens from a signed link or for the order's owner.
Route::get('checkout', [CheckoutController::class, 'index'])->name('checkout.index');
Route::post('checkout', [CheckoutController::class, 'store'])->name('checkout.store');
Route::get('checkout/complete/{order}', [CheckoutController::class, 'complete'])->name('checkout.complete');

// "Set your password" for accounts created at guest checkout (signed link in the order email).
Route::middleware('signed')->group(function () {
    Route::get('account/set-password/{user}', [SetPasswordController::class, 'show'])->whereNumber('user')->name('password.setup');
    Route::post('account/set-password/{user}', [SetPasswordController::class, 'store'])->whereNumber('user')->name('password.setup.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Customer account overview (Breeze's "dashboard").
    Route::view('account', 'dashboard')->name('dashboard');
});

Route::middleware('auth')->group(function () {
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Order history.
    Route::get('account/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('account/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('account/orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('account/orders/{order}/reorder', [OrderController::class, 'reorder'])->name('orders.reorder');

    // Address book.
    Route::get('account/addresses', [AddressController::class, 'index'])->name('addresses.index');
    Route::get('account/addresses/create', [AddressController::class, 'create'])->name('addresses.create');
    Route::post('account/addresses', [AddressController::class, 'store'])->name('addresses.store');
    Route::get('account/addresses/{address}/edit', [AddressController::class, 'edit'])->whereNumber('address')->name('addresses.edit');
    Route::put('account/addresses/{address}', [AddressController::class, 'update'])->whereNumber('address')->name('addresses.update');
    Route::post('account/addresses/{address}/default', [AddressController::class, 'makeDefault'])->whereNumber('address')->name('addresses.default');
    Route::delete('account/addresses/{address}', [AddressController::class, 'destroy'])->whereNumber('address')->name('addresses.destroy');
});

require __DIR__.'/auth.php';
