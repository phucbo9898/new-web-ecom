<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SerialStatus;
use App\Exceptions\CheckoutException;
use App\Exceptions\OrderStateException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\ShippingFee;
use Illuminate\Database\Eloquent\Model;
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

    /**
     * Cancel an order and put its units back: reserved or shipped serials return to stock (and the variant
     * is recounted), other lines add their quantity back. The order row is locked and its status checked
     * again, so a cancel racing with a staff change can't both win.
     *
     * @param  Model|null  $by  the User or Admin who cancelled it, null for the system
     * @param  string|null  $reason  a CancelReason value or someone's own words (shown to the customer)
     * @param  OrderStatus|null  $expected  the status the person saw; a different one aborts (stale page)
     * @param  string|null  $note  internal note for the status history (defaults to the reason)
     *
     * @throws OrderStateException when the order's status can't move to cancelled
     */
    public function cancel(Order $order, ?Model $by, ?string $reason = null, bool $byCustomer = false, ?OrderStatus $expected = null, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $by, $reason, $byCustomer, $expected, $note) {
            $locked = $this->lock($order, $expected);
            $from = $locked->status;
            $allowed = $byCustomer ? $from->isCancellableByCustomer() : $from->canTransitionTo(OrderStatus::Cancelled);
            if (! $allowed) {
                throw OrderStateException::notAllowed($locked, OrderStatus::Cancelled);
            }

            $this->restock($locked);

            $locked->forceFill([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ])->save();

            $this->logStatus($locked, $from, $by, filled($note) ? $note : $reason);

            return $locked;
        });
    }

    /**
     * Move an order forward (staff): confirmed, shipping, completed or refunded. Cancelling goes through cancel().
     *  - shipping: the order's reserved serials are sold, with sold_at and the warranty end date set;
     *  - completed: completed_at is set, a COD order is marked paid, products' sold_count goes up;
     *  - refunded: payment is marked refunded, shipped serials become "returned" for the warehouse to
     *    check, other lines go back in stock when $restock is true, sold_count goes down.
     *
     * @param  OrderStatus|null  $expected  the status the person saw; a different one aborts (stale page)
     *
     * @throws OrderStateException when the transition isn't allowed
     */
    public function advance(Order $order, OrderStatus $to, ?Model $by, ?OrderStatus $expected = null, ?string $note = null, bool $restock = true): Order
    {
        if ($to === OrderStatus::Cancelled || $to === OrderStatus::Pending) {
            throw OrderStateException::notAllowed($order, $to);
        }

        return DB::transaction(function () use ($order, $to, $by, $expected, $note, $restock) {
            $locked = $this->lock($order, $expected);
            $from = $locked->status;
            if (! $from->canTransitionTo($to)) {
                throw OrderStateException::notAllowed($locked, $to);
            }

            match ($to) {
                OrderStatus::Shipping => $this->sellSerials($locked),
                OrderStatus::Completed => $this->complete($locked),
                OrderStatus::Refunded => $this->refund($locked, $restock),
                default => null,
            };

            $locked->forceFill(['status' => $to])->save();
            $this->logStatus($locked, $from, $by, filled($note) ? $note : null);

            return $locked;
        });
    }

    /**
     * Give an order line another in-stock unit of the same variant (the warehouse picked a different one).
     * Only before the order ships.
     *
     * @throws OrderStateException
     */
    public function swapSerial(Order $order, ProductSerial $current, string $newNumber): ProductSerial
    {
        return DB::transaction(function () use ($order, $current, $newNumber) {
            $locked = $this->lock($order);
            if (! in_array($locked->status, [OrderStatus::Pending, OrderStatus::Confirmed], true)) {
                throw OrderStateException::serialNotSwappable($locked, "the order is {$locked->status->label()}.");
            }

            $current = ProductSerial::query()->lockForUpdate()->findOrFail($current->id);
            $item = $locked->items()->find($current->order_item_id);
            if (! $item || $current->status !== SerialStatus::Reserved) {
                throw OrderStateException::serialNotSwappable($locked, "{$current->serial_number} is not reserved for this order.");
            }

            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($current->product_variant_id);
            $replacement = $variant->serials()->where('serial_number', $newNumber)->lockForUpdate()->first();
            if (! $replacement || $replacement->status !== SerialStatus::InStock) {
                throw OrderStateException::serialNotSwappable($locked, "{$newNumber} is not an in-stock unit of {$variant->sku}.");
            }

            $current->update(['status' => SerialStatus::InStock, 'order_item_id' => null]);
            $replacement->update(['status' => SerialStatus::Reserved, 'order_item_id' => $item->id]);
            $this->inventory->syncStock($variant);

            return $replacement;
        });
    }

    /**
     * Correct the shipping details (staff, before the order ships).
     *
     * @param  array{recipient_name: string, phone: string, province: string, ward: string, address_line: string}  $shipping
     *
     * @throws OrderStateException
     */
    public function updateShipping(Order $order, array $shipping): Order
    {
        return DB::transaction(function () use ($order, $shipping) {
            $locked = $this->lock($order);
            if (! $locked->shippingIsEditable()) {
                throw OrderStateException::notEditable($locked);
            }

            $locked->update([
                'shipping_name' => $shipping['recipient_name'],
                'shipping_phone' => $shipping['phone'],
                'shipping_province' => $shipping['province'],
                'shipping_district' => null,
                'shipping_ward' => $shipping['ward'],
                'shipping_address_line' => $shipping['address_line'],
            ]);

            return $locked;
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

    /** Lock the order row; with $expected, refuse when someone changed its status meanwhile. */
    private function lock(Order $order, ?OrderStatus $expected = null): Order
    {
        $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
        if ($expected !== null && $locked->status !== $expected) {
            throw OrderStateException::stale($locked);
        }

        return $locked;
    }

    private function logStatus(Order $order, OrderStatus $from, ?Model $by, ?string $note): void
    {
        $order->statusHistories()->create([
            'from_status' => $from,
            'to_status' => $order->status,
            'changed_by_type' => $by?->getMorphClass(),
            'changed_by_id' => $by?->getKey(),
            'note' => $note,
        ]);
    }

    /** Put the units of every line back in stock (variants locked in id order). Shipped units come back too. */
    private function restock(Order $order): void
    {
        $this->eachVariantLine($order, function (OrderItem $item, ProductVariant $variant) {
            $released = ProductSerial::query()
                ->where('order_item_id', $item->id)->whereIn('status', [SerialStatus::Reserved, SerialStatus::Sold])
                ->update(['status' => SerialStatus::InStock, 'order_item_id' => null, 'sold_at' => null, 'warranty_expires_at' => null]);

            if ($released > 0 || $variant->product->track_serial) {
                $this->inventory->syncStock($variant);
            } else {
                $variant->increment('stock', $item->quantity);
            }
        });
    }

    /** The order ships: its reserved units are sold now and their warranty starts. */
    private function sellSerials(Order $order): void
    {
        $now = now();
        foreach ($order->items()->get() as $item) {
            /** @var OrderItem $item */
            ProductSerial::query()
                ->where('order_item_id', $item->id)->where('status', SerialStatus::Reserved)
                ->update([
                    'status' => SerialStatus::Sold,
                    'sold_at' => $now,
                    'warranty_expires_at' => $item->warranty_months > 0 ? $now->copy()->addMonthsNoOverflow($item->warranty_months) : null,
                ]);
        }
    }

    /** Delivered: the cash of a COD order has been collected, and the products count as sold. */
    private function complete(Order $order): void
    {
        $order->forceFill(['completed_at' => now()]);
        if ($order->payment_method === PaymentMethod::Cod && $order->payment_status !== PaymentStatus::Paid) {
            $order->forceFill(['payment_status' => PaymentStatus::Paid, 'paid_at' => now()]);
        }

        foreach ($order->items()->whereNotNull('product_id')->get() as $item) {
            Product::withTrashed()->whereKey($item->product_id)->increment('sold_count', $item->quantity);
        }
    }

    /** The customer sent the order back and got their money back. */
    private function refund(Order $order, bool $restock): void
    {
        if ($order->payment_status === PaymentStatus::Paid) {
            $order->forceFill(['payment_status' => PaymentStatus::Refunded]);
        }

        $this->eachVariantLine($order, function (OrderItem $item, ProductVariant $variant) use ($restock) {
            $returned = ProductSerial::query()
                ->where('order_item_id', $item->id)->where('status', SerialStatus::Sold)
                ->update(['status' => SerialStatus::Returned]);

            if ($returned === 0 && ! $variant->product->track_serial && $restock) {
                $variant->increment('stock', $item->quantity);
            }
        });

        foreach ($order->items()->whereNotNull('product_id')->get() as $item) {
            Product::withTrashed()->whereKey($item->product_id)
                ->update(['sold_count' => DB::raw('GREATEST(CAST(sold_count AS SIGNED) - '.(int) $item->quantity.', 0)')]);
        }
    }

    /**
     * Run $callback for each line whose variant still exists, with the variants locked in id order.
     *
     * @param  callable(OrderItem, ProductVariant): void  $callback
     */
    private function eachVariantLine(Order $order, callable $callback): void
    {
        $items = $order->items()->whereNotNull('product_variant_id')->get();
        $variants = ProductVariant::query()
            ->whereKey($items->pluck('product_variant_id')->unique()->all())
            ->orderBy('id')->lockForUpdate()->get()
            ->load(['product' => fn ($q) => $q->withTrashed()])
            ->keyBy('id');

        foreach ($items as $item) {
            if ($variant = $variants->get($item->product_variant_id)) {
                $callback($item, $variant);
            }
        }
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
