<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Services\WarrantyService;
use App\Support\Imei;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/** Warranty lookup by IMEI/serial (`?imei=`), open to guests. */
class WarrantyController extends Controller
{
    /** Lookups per minute per IP, so serial numbers can't be guessed in bulk. */
    public const MAX_LOOKUPS_PER_MINUTE = 10;

    public function __invoke(Request $request, WarrantyService $warranty): View|Response
    {
        $input = $request->query('imei');
        $number = WarrantyService::normalize($input);
        $view = ['input' => is_string($input) ? $input : '', 'number' => $number, 'result' => null, 'error' => null, 'searched' => false];

        if ($number === '') {
            return view('shop.warranty', $view);
        }

        if (! WarrantyService::isWellFormed($number)) {
            return view('shop.warranty', [...$view, 'error' => __('Enter an IMEI or serial number of 5 to 30 letters and digits.')]);
        }

        $key = 'warranty-lookup:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_LOOKUPS_PER_MINUTE)) {
            return response()->view('shop.warranty', [
                ...$view,
                'error' => __('Too many lookups. Please try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]),
            ], 429);
        }
        RateLimiter::hit($key, 60);

        $result = $warranty->lookup($number);

        return view('shop.warranty', [
            ...$view,
            'searched' => true,
            'result' => $result,
            // An unknown 15-digit number that fails the IMEI check digit was probably mistyped.
            'imeiTypo' => $result === null && Imei::looksLikeImei($number) && ! Imei::isValid($number),
        ]);
    }
}
