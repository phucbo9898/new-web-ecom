<?php

use App\Enums\ProductSort;
use App\Support\ProductFilters;

it('reads every filter from the query string', function () {
    $filters = ProductFilters::fromArray([
        'q' => 'iphone', 'brand' => ['apple', 'samsung'], 'price_min' => '5000000', 'price_max' => '20000000',
        'rating' => '4', 'in_stock' => '1', 'spec' => ['ram' => ['3', '4']], 'sort' => 'price_asc',
    ]);

    expect($filters->q)->toBe('iphone')
        ->and($filters->brands)->toBe(['apple', 'samsung'])
        ->and($filters->priceMin)->toBe(5_000_000)
        ->and($filters->priceMax)->toBe(20_000_000)
        ->and($filters->rating)->toBe(4)
        ->and($filters->inStock)->toBeTrue()
        ->and($filters->specs)->toBe(['ram' => [3, 4]])
        ->and($filters->sort)->toBe(ProductSort::PriceAsc)
        ->and($filters->hasFilters())->toBeTrue();
});

it('has no filters and the default sort order when the query string is empty', function () {
    $filters = ProductFilters::fromArray([]);

    expect($filters->q)->toBe('')
        ->and($filters->words())->toBe([])
        ->and($filters->hasFilters())->toBeFalse()
        ->and($filters->sort)->toBe(ProductSort::default())
        ->and($filters->query())->toBe([]);
});

it('trims the keyword, collapses spaces and splits it into at most five words', function () {
    $filters = ProductFilters::fromArray(['q' => "  iphone \t  16   pro  "]);
    expect($filters->q)->toBe('iphone 16 pro')
        ->and($filters->words())->toBe(['iphone', '16', 'pro']);

    expect(ProductFilters::fromArray(['q' => 'a b c d e f g'])->words())->toBe(['a', 'b', 'c', 'd', 'e']);
});

it('cuts a keyword longer than 100 characters', function () {
    $filters = ProductFilters::fromArray(['q' => str_repeat('ă', 150)]);

    expect(mb_strlen($filters->q))->toBe(ProductFilters::MAX_QUERY_LENGTH);
});

it('ignores a keyword that is not a string', function () {
    expect(ProductFilters::fromArray(['q' => ['x']])->q)->toBe('');
});

it('accepts prices with thousands separators', function (string $input) {
    expect(ProductFilters::fromArray(['price_min' => $input])->priceMin)->toBe(5_000_000);
})->with(['5000000', '5.000.000', '5,000,000', '5 000 000']);

it('drops prices that are not whole positive numbers', function (mixed $input) {
    expect(ProductFilters::fromArray(['price_min' => $input, 'price_max' => $input])->priceMin)->toBeNull();
})->with(['letters' => 'abc', 'negative' => '-5', 'exponent' => '1e9', 'unit' => '5.5tr', 'empty' => '', 'array' => [['x']], 'too long' => '9999999999999']);

it('swaps the price bounds when the minimum is above the maximum', function () {
    $filters = ProductFilters::fromArray(['price_min' => '20000000', 'price_max' => '5000000']);

    expect([$filters->priceMin, $filters->priceMax])->toBe([5_000_000, 20_000_000]);
});

it('keeps equal price bounds', function () {
    $filters = ProductFilters::fromArray(['price_min' => '0', 'price_max' => '0']);

    expect([$filters->priceMin, $filters->priceMax])->toBe([0, 0]);
});

it('accepts ratings from 1 to 5 only', function (mixed $input, ?int $expected) {
    expect(ProductFilters::fromArray(['rating' => $input])->rating)->toBe($expected);
})->with([['1', 1], ['5', 5], ['0', null], ['6', null], ['4.5', null], ['abc', null]]);

it('keeps only valid, distinct brand slugs and accepts a single one', function () {
    expect(ProductFilters::fromArray(['brand' => ['apple', 'Apple', 'apple', '../x', 'sony-1', ['x']]])->brands)->toBe(['apple', 'sony-1'])
        ->and(ProductFilters::fromArray(['brand' => 'apple'])->brands)->toBe(['apple']);
});

it('keeps only positive integer spec value ids under valid attribute codes', function () {
    $filters = ProductFilters::fromArray(['spec' => [
        'ram' => ['3', '3', 'x', '-1', '0', '7'],
        'Bad Code' => ['1'],
        'storage' => '5',
        'color' => [],
    ]]);

    expect($filters->specs)->toBe(['ram' => [3, 7], 'storage' => [5]]);
    expect(ProductFilters::fromArray(['spec' => 'x'])->specs)->toBe([]);
});

it('limits lists to 20 items', function () {
    $filters = ProductFilters::fromArray(['brand' => array_map(fn ($i) => "b$i", range(1, 30))]);

    expect($filters->brands)->toHaveCount(ProductFilters::MAX_ITEMS);
});

it('falls back to the default sort order for unknown values', function (mixed $input) {
    expect(ProductFilters::fromArray(['sort' => $input])->sort)->toBe(ProductSort::default());
})->with(['unknown' => 'cheapest', 'empty' => '', 'array' => [['price_asc']], 'null' => null]);

it('builds query parameters without one filter value', function () {
    $filters = ProductFilters::fromArray([
        'q' => 'phone', 'brand' => ['apple', 'sony'], 'price_min' => '1', 'price_max' => '2', 'spec' => ['ram' => ['3', '4'], 'os' => ['9']], 'sort' => 'newest',
    ]);

    expect($filters->queryWithout('brand', 'apple')['brand'])->toBe(['sony'])
        ->and($filters->queryWithout('price'))->not->toHaveKeys(['price_min', 'price_max'])
        ->and($filters->queryWithout('spec.ram', 3)['spec'])->toBe(['os' => [9], 'ram' => [4]])
        ->and($filters->queryWithout('spec.os', 9)['spec'])->toBe(['ram' => [3, 4]])
        ->and($filters->queryWithoutFilters())->toBe(['q' => 'phone', 'sort' => 'newest']);

    expect(ProductFilters::fromArray(['brand' => ['apple']])->queryWithout('brand', 'apple'))->toBe([]);
});
