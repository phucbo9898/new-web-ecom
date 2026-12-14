<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * The order could not be placed as the shopper saw it. `backToCart` problems (empty cart, a product
 * hidden or short of stock) send them to the cart; a changed total sends them back to checkout to review.
 */
class CheckoutException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $backToCart = true)
    {
        parent::__construct($message);
    }

    public static function emptyCart(): self
    {
        return new self(__('Your cart is empty.'));
    }

    public static function cartChanged(): self
    {
        return new self(__('Some products in your cart are no longer available in the quantity you chose. Please review your cart.'));
    }

    public static function totalChanged(): self
    {
        return new self(__('Prices in your cart have changed. Please review the new total and place your order again.'), backToCart: false);
    }
}
