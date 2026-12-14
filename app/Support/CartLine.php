<?php

namespace App\Support;

use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;

/**
 * One cart row as the cart page shows it. Prices are the variant's current price (VND); the order
 * snapshots them at checkout. A line with an issue is left out of the totals and blocks checkout.
 */
final readonly class CartLine
{
    public const UNAVAILABLE = 'unavailable';

    public const OUT_OF_STOCK = 'out_of_stock';

    public const NOT_ENOUGH_STOCK = 'not_enough_stock';

    public function __construct(
        public CartItem $item,
        public ProductVariant $variant,
        public Product $product,
        /** The product is shown in the shop and the variant is active. */
        private bool $visible,
    ) {}

    public function quantity(): int
    {
        return $this->item->quantity;
    }

    public function unitPrice(): int
    {
        return $this->variant->price;
    }

    public function lineTotal(): int
    {
        return $this->unitPrice() * $this->quantity();
    }

    public function stock(): int
    {
        return max(0, $this->variant->stock);
    }

    /** Highest quantity the customer may set now. */
    public function maxQuantity(): int
    {
        return min($this->stock(), CartService::MAX_PER_ITEM);
    }

    public function issue(): ?string
    {
        return match (true) {
            ! $this->visible || ! $this->variant->is_active => self::UNAVAILABLE,
            $this->stock() === 0 => self::OUT_OF_STOCK,
            $this->quantity() > $this->stock() => self::NOT_ENOUGH_STOCK,
            default => null,
        };
    }

    public function isPurchasable(): bool
    {
        return $this->issue() === null;
    }

    public function issueMessage(): ?string
    {
        return match ($this->issue()) {
            self::UNAVAILABLE => __('This product is no longer available. Please remove it.'),
            self::OUT_OF_STOCK => __('Out of stock. Please remove it to continue.'),
            self::NOT_ENOUGH_STOCK => __('Only :count left in stock. Please lower the quantity.', ['count' => $this->stock()]),
            default => null,
        };
    }

    /** Product page URL with this variant selected, or null when the product is no longer shown. */
    public function url(): ?string
    {
        return $this->visible ? route('products.show', ['slug' => $this->product->slug, 'variant' => $this->variant->id]) : null;
    }
}
