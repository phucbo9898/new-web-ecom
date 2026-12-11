<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => __('Unpaid'),
            self::Pending => __('Processing'),
            self::Paid => __('Paid'),
            self::Failed => __('Payment failed'),
            self::Refunded => __('Refunded'),
        };
    }

    /** @return array<string, string> value => label, for <select> options */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
