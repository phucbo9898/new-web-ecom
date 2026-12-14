<?php

use App\Support\Imei;

it('accepts IMEIs with a correct check digit', function (string $imei) {
    expect(Imei::isValid($imei))->toBeTrue();
})->with(['490154203237518', '356938035643809', '353918053785826']);

it('rejects IMEIs with a wrong check digit', function (string $imei) {
    expect(Imei::isValid($imei))->toBeFalse();
})->with(['490154203237517', '356938035643800']);

it('rejects values that are not 15 digits', function (string $value) {
    expect(Imei::looksLikeImei($value))->toBeFalse()
        ->and(Imei::isValid($value))->toBeFalse();
})->with(['', '49015420323751', '4901542032375180', '49015420323751A', 'SN-ABC-123']);

it('appends the Luhn check digit to 14 digits', function (string $body, string $imei) {
    expect(Imei::withCheckDigit($body))->toBe($imei)
        ->and(Imei::isValid(Imei::withCheckDigit($body)))->toBeTrue();
})->with([
    ['49015420323751', '490154203237518'],
    ['35693803564380', '356938035643809'],
    ['35391805378582', '353918053785826'],
]);

it('refuses an IMEI body that is not 14 digits', function (string $body) {
    Imei::withCheckDigit($body);
})->with(['', '3569380356438', '356938035643809', '3569380356438A'])->throws(InvalidArgumentException::class);
