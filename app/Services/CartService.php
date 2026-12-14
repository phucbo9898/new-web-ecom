<?php

namespace App\Services;

use App\Enums\CartResult;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\CartLine;
use App\Support\CartOutcome;
use App\Support\ShippingFee;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The shopper's cart. Customers (`web` guard) have one cart on user_id; guests get a cart whose id
 * is kept in the session, merged into the customer's cart when they log in or register (MergeGuestCart).
 * Quantities are capped by stock and MAX_PER_ITEM; stock is only reserved at checkout.
 */
class CartService
{
    public const MAX_PER_ITEM = 10;

    /** Guest carts untouched for this long are pruned (Cart::prunable). */
    public const GUEST_CART_DAYS = 30;

    private const SESSION_KEY = 'cart_id';

    public function __construct(private Session $session) {}

    /** The current cart, or null when there is none yet (no query for a guest without one). */
    public function cart(): ?Cart
    {
        if ($user = $this->customer()) {
            return Cart::query()->where('user_id', $user->id)->first();
        }

        $id = $this->session->get(self::SESSION_KEY);

        return is_int($id) ? Cart::query()->whereNull('user_id')->find($id) : null;
    }

    /** Number of units in the cart, for the header badge. */
    public function count(): int
    {
        return (int) $this->cart()?->items()->sum('quantity');
    }

    /** @return Collection<int, CartLine> in the order the items were added */
    public function lines(?Cart $cart = null): Collection
    {
        $cart ??= $this->cart();
        if (! $cart) {
            return collect();
        }

        $items = $cart->items()
            ->with(['variant.options', 'variant.product' => fn ($q) => $q->withTrashed()->with('media')])
            ->orderBy('id')
            ->get();

        $visible = Product::query()->visible()
            ->whereKey($items->pluck('variant.product_id')->unique()->all())
            ->pluck('id')->flip();

        return $items->map(fn (CartItem $item) => new CartLine(
            $item, $item->variant, $item->variant->product, $visible->has($item->variant->product_id),
        ));
    }

    /**
     * Totals of the purchasable lines (lines with an issue are left out).
     *
     * @param  Collection<int, CartLine>  $lines
     * @return array{count: int, subtotal: int, shipping_fee: int, total: int, has_issues: bool, free_shipping_threshold: int}
     */
    public function summary(Collection $lines): array
    {
        $purchasable = $lines->filter(fn (CartLine $line) => $line->isPurchasable());
        $subtotal = $purchasable->sum(fn (CartLine $line) => $line->lineTotal());
        $shipping = ShippingFee::forSubtotal($subtotal);

        return [
            'count' => $lines->sum(fn (CartLine $line) => $line->quantity()),
            'subtotal' => $subtotal,
            'shipping_fee' => $shipping,
            'total' => $subtotal + $shipping,
            'has_issues' => $purchasable->count() !== $lines->count(),
            'free_shipping_threshold' => ShippingFee::freeThreshold(),
        ];
    }

    public function add(ProductVariant $variant, int $quantity = 1): CartOutcome
    {
        if (! $this->isBuyable($variant)) {
            return new CartOutcome(CartResult::Unavailable);
        }
        if ($variant->stock <= 0) {
            return new CartOutcome(CartResult::OutOfStock);
        }

        return DB::transaction(function () use ($variant, $quantity) {
            $cart = $this->cartOrCreate();
            $item = $cart->items()->where('product_variant_id', $variant->id)->lockForUpdate()->first();
            [$qty, $result] = $this->limit(($item->quantity ?? 0) + $quantity, $variant->stock, CartResult::Added);

            if ($item) {
                $item->update(['quantity' => $qty]);
            } else {
                $cart->items()->create(['product_variant_id' => $variant->id, 'quantity' => $qty]);
            }
            $cart->touch();

            return new CartOutcome($result, $qty, $variant->stock);
        });
    }

    /** Set a line's quantity; 0 removes it. */
    public function update(CartItem $item, int $quantity): CartOutcome
    {
        if ($quantity <= 0) {
            return $this->remove($item);
        }

        $variant = ProductVariant::query()->findOrFail($item->product_variant_id);
        if (! $this->isBuyable($variant)) {
            return new CartOutcome(CartResult::Unavailable, $item->quantity);
        }
        if ($variant->stock <= 0) {
            return new CartOutcome(CartResult::OutOfStock, $item->quantity);
        }

        [$qty, $result] = $this->limit($quantity, $variant->stock, CartResult::Updated);
        $item->update(['quantity' => $qty]);
        $item->cart->touch();

        return new CartOutcome($result, $qty, $variant->stock);
    }

    public function remove(CartItem $item): CartOutcome
    {
        $item->delete();

        return new CartOutcome(CartResult::Removed);
    }

    public function clear(): void
    {
        $this->cart()?->items()->delete();
    }

    /** A line of the current cart, or null (another shopper's line, or no cart). */
    public function findItem(int $id): ?CartItem
    {
        return $this->cart()?->items()->with('cart')->find($id);
    }

    /**
     * Move the guest cart of this session into the customer's cart: quantities of the same variant
     * are added up (capped by MAX_PER_ITEM and stock). Called when a customer logs in or registers.
     */
    public function mergeGuestCart(User $user): void
    {
        $guestId = $this->session->pull(self::SESSION_KEY);
        $guest = is_int($guestId) ? Cart::query()->whereNull('user_id')->with('items.variant')->find($guestId) : null;
        if (! $guest) {
            return;
        }

        DB::transaction(function () use ($guest, $user) {
            $cart = Cart::query()->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $cart) {
                $guest->update(['user_id' => $user->id, 'session_id' => null]);

                return;
            }

            $existing = $cart->items()->get()->keyBy('product_variant_id');
            foreach ($guest->items as $item) {
                $current = $existing->get($item->product_variant_id);
                $qty = min(($current->quantity ?? 0) + $item->quantity, self::MAX_PER_ITEM);
                if ($item->variant->stock > 0) {
                    $qty = min($qty, $item->variant->stock);
                }

                $current
                    ? $current->update(['quantity' => $qty])
                    : $cart->items()->create(['product_variant_id' => $item->product_variant_id, 'quantity' => $qty]);
            }

            $guest->delete();
            $cart->touch();
        });
    }

    /** The variant can be sold: it is active and its product is shown in the shop. */
    public function isBuyable(ProductVariant $variant): bool
    {
        return $variant->is_active && Product::query()->visible()->whereKey($variant->product_id)->exists();
    }

    private function customer(): ?User
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User ? $user : null;
    }

    private function cartOrCreate(): Cart
    {
        if ($user = $this->customer()) {
            return Cart::query()->firstOrCreate(['user_id' => $user->id]);
        }

        $cart = $this->cart() ?? Cart::query()->create(['session_id' => $this->session->getId()]);
        $this->session->put(self::SESSION_KEY, $cart->id);

        return $cart;
    }

    /** @return array{int, CartResult} the allowed quantity and the result to report */
    private function limit(int $wanted, int $stock, CartResult $ok): array
    {
        $max = min($stock, self::MAX_PER_ITEM);
        if ($wanted <= $max) {
            return [$wanted, $ok];
        }

        return [$max, $stock < self::MAX_PER_ITEM ? CartResult::LimitedByStock : CartResult::LimitedByMax];
    }
}
