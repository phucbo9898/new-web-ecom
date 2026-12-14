<?php

use App\Enums\ProductSort;

it('reads a known sort order', function () {
    expect(ProductSort::fromInput('price_desc'))->toBe(ProductSort::PriceDesc)
        ->and(ProductSort::fromInput('best_selling'))->toBe(ProductSort::BestSelling);
});

it('uses "featured" as the default sort order', function () {
    expect(ProductSort::default())->toBe(ProductSort::Featured)
        ->and(ProductSort::fromInput(null))->toBe(ProductSort::Featured)
        ->and(ProductSort::fromInput('PRICE_ASC'))->toBe(ProductSort::Featured);
});
