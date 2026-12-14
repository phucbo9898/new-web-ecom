<?php

use App\Support\Phone;

it('normalizes spaces, dots, dashes, brackets and the +84 prefix', function (string $input, string $expected) {
    expect(Phone::normalize($input))->toBe($expected);
})->with([
    ['0901234567', '0901234567'],
    [' 0901 234 567 ', '0901234567'],
    ['090.123.4567', '0901234567'],
    ['090-123-4567', '0901234567'],
    ['(028) 3823 4567', '02838234567'],
    ['+84 901 234 567', '0901234567'],
    ['84901234567', '0901234567'],
]);

it('leaves non-strings alone', function () {
    expect(Phone::normalize(null))->toBeNull()->and(Phone::normalize(123))->toBe(123);
});

it('accepts mobile and landline numbers', function (string $phone) {
    expect(Phone::isValid($phone))->toBeTrue();
})->with(['0901234567', '0381234567', '0561234567', '0701234567', '0851234567', '02838234567']);

it('rejects other numbers', function (mixed $phone) {
    expect(Phone::isValid($phone))->toBeFalse();
})->with(['', '090123456', '09012345678', '0101234567', '0601234567', '0281234567', '+84901234567', '09o1234567', null]);
