<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Shop\CartController;
use App\Http\Controllers\Shop\CategoryController;
use App\Http\Controllers\Shop\CompareController;
use App\Http\Controllers\Shop\HomeController;
use App\Http\Controllers\Shop\ProductController;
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

Route::middleware(['auth', 'verified'])->group(function () {
    // Customer account overview (Breeze's "dashboard").
    Route::view('account', 'dashboard')->name('dashboard');
});

Route::middleware('auth')->group(function () {
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
