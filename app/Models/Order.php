<?php

namespace App\Models;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Amounts are VND integers. Shipping address fields are a snapshot taken at checkout.
 * Change `status` only through OrderService so the transition is validated and logged.
 */
#[Fillable([
    'code', 'user_id', 'status', 'payment_method', 'payment_status',
    'subtotal', 'discount_amount', 'shipping_fee', 'total', 'coupon_id', 'coupon_code',
    'customer_email', 'shipping_name', 'shipping_phone', 'shipping_province', 'shipping_district',
    'shipping_ward', 'shipping_address_line', 'note', 'locale',
    'payment_expires_at', 'paid_at', 'completed_at', 'cancelled_at', 'cancel_reason',
])]
class Order extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'subtotal' => 'integer',
            'discount_amount' => 'integer',
            'shipping_fee' => 'integer',
            'total' => 'integer',
            'payment_expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** The cancel reason in the current language (a CancelReason value), or the customer's own words. */
    public function cancelReasonLabel(): ?string
    {
        return CancelReason::tryFrom((string) $this->cancel_reason)?->label() ?? $this->cancel_reason;
    }

    /** Number of units in the order (items must be loaded or counted as items_sum_quantity). */
    public function unitCount(): int
    {
        return array_key_exists('items_sum_quantity', $this->getAttributes())
            ? (int) $this->items_sum_quantity
            : (int) $this->items->sum('quantity');
    }

    /** Staff may correct the shipping details until the order ships. */
    public function shippingIsEditable(): bool
    {
        return in_array($this->status, [OrderStatus::Pending, OrderStatus::Confirmed], true);
    }

    public function isGuestOrder(): bool
    {
        return $this->user_id === null;
    }

    public function shippingAddress(): string
    {
        return collect([$this->shipping_address_line, $this->shipping_ward, $this->shipping_district, $this->shipping_province])
            ->filter()->implode(', ');
    }
}
