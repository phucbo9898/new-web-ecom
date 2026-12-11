<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cod = 'cod';
    case Vnpay = 'vnpay';
    case Momo = 'momo';
    case Stripe = 'stripe';

    public function label(): string
    {
        return match ($this) {
            self::Cod => __('Cash on delivery'),
            self::Vnpay => __('VNPay'),
            self::Momo => __('MoMo'),
            self::Stripe => __('Credit/debit card (Stripe)'),
        };
    }

    /** @return array<string, string> value => label, for <select> options */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }

    public function isOnline(): bool
    {
        return $this !== self::Cod;
    }
}
