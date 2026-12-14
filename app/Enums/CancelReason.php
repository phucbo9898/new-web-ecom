<?php

namespace App\Enums;

/**
 * Why an order was cancelled. Customers pick from forCustomers(), staff from forStaff(); "other" is
 * stored as the person's own words instead of the value (Order::cancelReasonLabel() shows either).
 * Labels are shown to the customer, so they speak to them.
 */
enum CancelReason: string
{
    // Given by the customer.
    case ChangedMind = 'changed_mind';
    case FoundCheaper = 'found_cheaper';
    case WrongItems = 'wrong_items';
    case WrongAddress = 'wrong_address';
    case TooSlow = 'too_slow';

    // Given by staff.
    case CustomerRequest = 'customer_request';
    case Unreachable = 'unreachable';
    case OutOfStock = 'out_of_stock';
    case DeliveryFailed = 'delivery_failed';

    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::ChangedMind => __('I changed my mind'),
            self::FoundCheaper => __('I found a better price elsewhere'),
            self::WrongItems => __('I want to change products or quantities'),
            self::WrongAddress => __('I want to change the shipping address'),
            self::TooSlow => __('Delivery takes too long'),
            self::CustomerRequest => __('Cancelled at your request'),
            self::Unreachable => __('We could not reach you to confirm the order'),
            self::OutOfStock => __('The product is out of stock'),
            self::DeliveryFailed => __('The delivery was unsuccessful'),
            self::Other => __('Other reason'),
        };
    }

    /** @return list<self> */
    public static function forCustomers(): array
    {
        return [self::ChangedMind, self::FoundCheaper, self::WrongItems, self::WrongAddress, self::TooSlow, self::Other];
    }

    /** @return list<self> */
    public static function forStaff(): array
    {
        return [self::CustomerRequest, self::Unreachable, self::OutOfStock, self::DeliveryFailed, self::Other];
    }

    /**
     * @param  list<self>|null  $cases  defaults to every case
     * @return array<string, string> value => label, for <select> options
     */
    public static function options(?array $cases = null): array
    {
        return collect($cases ?? self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
