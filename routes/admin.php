<?php

use App\Http\Controllers\Admin\AttributeController;
use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\SerialController;
use Illuminate\Support\Facades\Route;

/*
| Admin routes — loaded from bootstrap/app.php with the "web" middleware group,
| URL prefix "/admin" and name prefix "admin.". English UI only (SetAdminLocale).
*/

Route::middleware('guest:admin')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});

Route::middleware(['auth:admin', 'admin.active'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/', DashboardController::class)->middleware('can:dashboard.view')->name('dashboard');

    Route::middleware('can:catalog.manage')->group(function () {
        Route::resource('categories', CategoryController::class)->except('show');
        Route::resource('brands', BrandController::class)->except('show');
        Route::resource('attributes', AttributeController::class)->except('show');
        Route::resource('products', ProductController::class)->except('show');
        Route::post('products/{product}/restore', [ProductController::class, 'restore'])->whereNumber('product')->name('products.restore');
    });

    Route::middleware('can:inventory.manage')->group(function () {
        Route::get('products/{product}/serials', [SerialController::class, 'index'])->name('products.serials.index');
        Route::post('products/{product}/serials', [SerialController::class, 'store'])->name('products.serials.store');
        Route::patch('serials/{serial}', [SerialController::class, 'update'])->name('serials.update');
        Route::delete('serials/{serial}', [SerialController::class, 'destroy'])->name('serials.destroy');
    });

    Route::middleware('can:orders.view')->group(function () {
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::get('orders/{order}/invoice', [OrderController::class, 'invoice'])->name('orders.invoice');
    });

    Route::middleware('can:orders.manage')->group(function () {
        Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
        Route::patch('orders/{order}/shipping', [OrderController::class, 'updateShipping'])->name('orders.shipping');
        Route::patch('orders/{order}/serials/{serial}', [OrderController::class, 'swapSerial'])->name('orders.serials.swap');
    });
});
