<?php

namespace App\Support;

use App\Models\Setting;

/** Flat shipping fee, free from a threshold (store settings `shipping_fee`, `free_shipping_threshold`). VND. */
final class ShippingFee
{
    /** A threshold of 0 turns free shipping off; an empty order ships free (nothing to ship). */
    public static function calculate(int $subtotal, int $flatFee, int $freeThreshold): int
    {
        if ($subtotal <= 0 || ($freeThreshold > 0 && $subtotal >= $freeThreshold)) {
            return 0;
        }

        return max(0, $flatFee);
    }

    public static function forSubtotal(int $subtotal): int
    {
        return self::calculate($subtotal, (int) Setting::get('shipping_fee', 0), self::freeThreshold());
    }

    public static function freeThreshold(): int
    {
        return (int) Setting::get('free_shipping_threshold', 0);
    }
}
