<?php

use App\Enums\SerialStatus;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariant;

it('seeds a consistent demo catalog', function () {
    $this->seed();

    expect(Admin::where('email', 'admin@techshop.test')->first()->hasRole('Super Admin'))->toBeTrue();

    $product = Product::with('variants.options.attribute', 'category')->whereSlug('iphone-16-pro-max', 'vi')->firstOrFail();
    expect($product->getTranslation('name', 'en'))->toBe('iPhone 16 Pro Max')
        ->and($product->category->getTranslation('name', 'vi'))->toBe('Điện thoại')
        ->and($product->variants)->toHaveCount(4)
        ->and($product->variants->where('is_default', true))->toHaveCount(1);

    app()->setLocale('en');
    expect($product->variants->first()->optionLabel())->toBe('Natural Titanium / 256GB');

    // Serial-tracked variants: stock equals the number of in-stock IMEIs.
    ProductVariant::with('product')->get()->each(function (ProductVariant $variant) {
        $serials = $variant->serials()->where('status', SerialStatus::InStock)->count();
        expect($serials)->toBe($variant->product->track_serial ? $variant->stock : 0);
    });
});
