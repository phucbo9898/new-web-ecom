<?php

namespace App\Exceptions;

use App\Enums\OrderStatus;
use App\Models\Order;
use InvalidArgumentException;

/** An order change that its current state doesn't allow. Messages are for staff (admin is English). */
class OrderStateException extends InvalidArgumentException
{
    public static function notAllowed(Order $order, OrderStatus $to): self
    {
        return new self("Order {$order->code} is {$order->status->label()} and cannot be moved to {$to->label()}.");
    }

    /** Someone else changed the order after the page was loaded. */
    public static function stale(Order $order): self
    {
        return new self("Order {$order->code} was changed by someone else and is now {$order->status->label()}. Check it and try again.");
    }

    public static function notEditable(Order $order): self
    {
        return new self("Order {$order->code} is {$order->status->label()}; the shipping details can no longer be changed.");
    }

    public static function serialNotSwappable(Order $order, string $reason): self
    {
        return new self("IMEI not changed on order {$order->code}: {$reason}");
    }
}
