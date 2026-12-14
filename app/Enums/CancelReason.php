<?php

namespace App\Enums;

/**
 * Why a customer cancelled their order. Stored in orders.cancel_reason as the value; "other" stores
 * the customer's own words instead (Order::cancelReasonLabel() shows either).
 */
enum CancelReason: string
{
    case ChangedMind = 'changed_mind';
    case FoundCheaper = 'found_cheaper';
    case WrongItems = 'wrong_items';
    case WrongAddress = 'wrong_address';
    case TooSlow = 'too_slow';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ChangedMind => __('I changed my mind'),
            self::FoundCheaper => __('I found a better price elsewhere'),
            self::WrongItems => __('I want to change products or quantities'),
            self::WrongAddress => __('I want to change the shipping address'),
            self::TooSlow => __('Delivery takes too long'),
            self::Other => __('Other reason'),
        };
    }

    /** @return array<string, string> value => label, for <select> options */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
