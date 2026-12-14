<?php

namespace App\Support;

use App\Enums\CartResult;
use App\Services\CartService;

/** What a cart change did: the result, the line's quantity afterwards and the stock it was checked against. */
final readonly class CartOutcome
{
    public function __construct(
        public CartResult $result,
        public int $quantity = 0,
        public int $stock = 0,
    ) {}

    public function message(): string
    {
        return match ($this->result) {
            CartResult::Added => __('Added to your cart.'),
            CartResult::Updated => __('Your cart was updated.'),
            CartResult::Removed => __('Removed from your cart.'),
            CartResult::LimitedByStock => __('Only :count left in stock, so your cart has :count.', ['count' => $this->stock]),
            CartResult::LimitedByMax => __('You can buy at most :max of each product.', ['max' => CartService::MAX_PER_ITEM]),
            CartResult::OutOfStock => __('This product is out of stock.'),
            CartResult::Unavailable => __('This product is no longer available.'),
        };
    }
}
