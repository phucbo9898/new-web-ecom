<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SerialStatus;
use App\Exceptions\CheckoutException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\ShippingFee;
use Illuminate\Support\Facades\DB;

/**
 * Turns a cart into an order. Everything runs in one transaction with the variant rows locked
 * (lockForUpdate), so two shoppers can never buy the same last unit: stock is checked and decremented
 * under the lock, and serial-tracked units are reserved for the order item (stock = in-stock serials).
 */
class OrderService
{
    /** Order codes: "TS" + yymmdd + 6 characters without look-alikes (0/O, 1/I). */
    private const CODE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(private InventoryService $inventory) {}

    /**
     * @param  array{recipient_name: string, phone: string, province: string, ward: string, address_line: string}  $shipping
     * @param  int|null  $expectedTotal  the total the shopper saw; a different total aborts the order
     *
     * @throws CheckoutException when the cart is empty, a line can't be bought, or the total changed
     */
    public function placeCodOrder(Cart $cart, array $shipping, string $email, ?User $user, ?string $note = null, ?int $expectedTotal = null): Order
    {
        return DB::transaction(function () use ($cart, $shipping, $email, $user, $note, $expectedTotal) {
            $items = $cart->items()->orderBy('product_variant_id')->get();
            if ($items->isEmpty()) {
                throw CheckoutException::emptyCart();
            }

            // Lock in id order so concurrent checkouts can't deadlock.
            $variants = ProductVariant::query()
                ->whereKey($items->pluck('product_variant_id')->all())
                ->orderBy('id')->lockForUpdate()->get()
                ->load(['options', 'product' => fn ($q) => $q->withTrashed()])
                ->keyBy('id');
            $visible = Product::query()->visible()->whereKey($variants->pluck('product_id')->all())->pluck('id')->flip();

            foreach ($items as $item) {
                $variant = $variants->get($item->product_variant_id);
                if (! $variant?->is_active || ! $visible->has($variant->product_id) || $variant->stock < $item->quantity) {
                    throw CheckoutException::cartChanged();
                }
            }

            $subtotal = $items->sum(fn (CartItem $item) => $variants[$item->product_variant_id]->price * $item->quantity);
            $shippingFee = ShippingFee::forSubtotal($subtotal);
            $total = $subtotal + $shippingFee;
            if ($expectedTotal !== null && $expectedTotal !== $total) {
                throw CheckoutException::totalChanged();
            }

            $order = Order::query()->create([
                'code' => $this->newCode(),
                'user_id' => $user?->id,
                'status' => OrderStatus::Pending,
                'payment_method' => PaymentMethod::Cod,
                'payment_status' => PaymentStatus::Unpaid,
                'subtotal' => $subtotal,
                'discount_amount' => 0,
                'shipping_fee' => $shippingFee,
                'total' => $total,
                'customer_email' => $email,
                'shipping_name' => $shipping['recipient_name'],
                'shipping_phone' => $shipping['phone'],
                'shipping_province' => $shipping['province'],
                'shipping_district' => null,
                'shipping_ward' => $shipping['ward'],
                'shipping_address_line' => $shipping['address_line'],
                'note' => filled($note) ? $note : null,
                'locale' => app()->getLocale(),
            ]);

            foreach ($items as $item) {
                $this->addItem($order, $variants[$item->product_variant_id], $item->quantity);
            }

            $order->statusHistories()->create([
                'from_status' => null,
                'to_status' => OrderStatus::Pending,
                'changed_by_type' => $user ? $user->getMorphClass() : null,
                'changed_by_id' => $user?->id,
                'note' => 'Order placed',
            ]);

            $cart->items()->delete();

            return $order;
        });
    }

    public function newCode(): string
    {
        do {
            $suffix = collect(range(1, 6))->map(fn () => self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)])->implode('');
            $code = 'TS'.now()->format('ymd').$suffix;
        } while (Order::query()->where('code', $code)->exists());

        return $code;
    }

    /** Snapshot the line and take the units out of stock (the variant row is locked by the caller). */
    private function addItem(Order $order, ProductVariant $variant, int $quantity): void
    {
        $product = $variant->product;
        $orderItem = $order->items()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'variant_name' => $variant->optionLabel() ?: null,
            'sku' => $variant->sku,
            'unit_price' => $variant->price,
            'quantity' => $quantity,
            'line_total' => $variant->price * $quantity,
            'warranty_months' => $product->warranty_months ?? 0,
        ]);

        if (! $product->track_serial) {
            $variant->decrement('stock', $quantity);

            return;
        }

        $serials = $variant->availableSerials()->orderBy('id')->limit($quantity)->lockForUpdate()->pluck('id');
        if ($serials->count() < $quantity) {
            throw CheckoutException::cartChanged();
        }

        $variant->serials()->whereKey($serials->all())->update([
            'status' => SerialStatus::Reserved,
            'order_item_id' => $orderItem->id,
        ]);
        $this->inventory->syncStock($variant);
    }
}
