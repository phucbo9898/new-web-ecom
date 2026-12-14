<?php

use App\Enums\SerialStatus;
use App\Enums\WarrantyStatus;
use App\Services\WarrantyService;
use Illuminate\Support\Carbon;

it('is active while the warranty has not ended', function () {
    expect(WarrantyStatus::forSerial(SerialStatus::Sold, Carbon::now()->addDay(), true))->toBe(WarrantyStatus::Active);
});

it('is expired once the end date has passed', function () {
    expect(WarrantyStatus::forSerial(SerialStatus::Sold, Carbon::now()->subSecond(), true))->toBe(WarrantyStatus::Expired);
});

it('has no warranty when sold with zero months', function () {
    expect(WarrantyStatus::forSerial(SerialStatus::Sold, null, false))->toBe(WarrantyStatus::None);
});

it('is not activated for a sold unit without a sale date', function () {
    expect(WarrantyStatus::forSerial(SerialStatus::Sold, null, true))->toBe(WarrantyStatus::NotActivated);
});

it('is not activated for units still with the store', function (SerialStatus $status) {
    expect(WarrantyStatus::forSerial($status, Carbon::now()->addYear(), true))->toBe(WarrantyStatus::NotActivated);
})->with([SerialStatus::InStock, SerialStatus::Reserved, SerialStatus::Defective]);

it('is void for returned units', function () {
    expect(WarrantyStatus::forSerial(SerialStatus::Returned, Carbon::now()->addYear(), true))->toBe(WarrantyStatus::Void);
});

it('normalizes what customers type', function (mixed $input, string $expected) {
    expect(WarrantyService::normalize($input))->toBe($expected);
})->with([
    ['35 693803 564380 9', '356938035643809'],
    ['  c02xg0fd-jgh5 ', 'C02XG0FDJGH5'],
    ['SN.123/456', 'SN123456'],
    [['array'], ''],
    [null, ''],
]);

it('accepts 5 to 30 letters and digits', function (string $number, bool $ok) {
    expect(WarrantyService::isWellFormed($number))->toBe($ok);
})->with([
    ['ABC12', true],
    [str_repeat('9', 30), true],
    ['AB12', false],
    [str_repeat('9', 31), false],
    ['ABC_123', false],
    ['ĐT12345', false],
]);
