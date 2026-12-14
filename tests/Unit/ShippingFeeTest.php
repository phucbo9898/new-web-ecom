<?php

use App\Support\ShippingFee;

it('charges the flat fee below the free-shipping threshold', function () {
    expect(ShippingFee::calculate(4_999_999, 30_000, 5_000_000))->toBe(30_000);
});

it('ships for free from the threshold', function (int $subtotal) {
    expect(ShippingFee::calculate($subtotal, 30_000, 5_000_000))->toBe(0);
})->with([5_000_000, 12_000_000]);

it('always charges the flat fee when the threshold is 0', function () {
    expect(ShippingFee::calculate(50_000_000, 30_000, 0))->toBe(30_000);
});

it('charges nothing for an empty order', function () {
    expect(ShippingFee::calculate(0, 30_000, 5_000_000))->toBe(0);
});

it('never charges a negative fee', function () {
    expect(ShippingFee::calculate(100_000, -5, 0))->toBe(0);
});
