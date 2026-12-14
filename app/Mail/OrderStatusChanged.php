<?php

namespace App\Mail;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\OrderLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Tells the customer their order moved on (confirmed, shipping, completed, cancelled, refunded).
 * Queued after the commit and sent in the order's language. The status is captured when the email is
 * created: the queued job reloads the order, which may have moved on by the time it is sent.
 */
class OrderStatusChanged extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public OrderStatus $status;

    public function __construct(public Order $order, ?OrderStatus $status = null)
    {
        $this->status = $status ?? $order->status;
        $this->afterCommit();
    }

    /** Send it to the order's email in the order's language. */
    public static function notify(Order $order): void
    {
        Mail::to($order->customer_email)->locale($order->locale)->queue(new self($order));
    }

    public function envelope(): Envelope
    {
        $code = $this->order->code;

        return new Envelope(subject: match ($this->status) {
            OrderStatus::Confirmed => __('Order :code has been confirmed', ['code' => $code]),
            OrderStatus::Shipping => __('Order :code is on its way', ['code' => $code]),
            OrderStatus::Completed => __('Order :code has been delivered', ['code' => $code]),
            OrderStatus::Cancelled => __('Order :code has been cancelled', ['code' => $code]),
            OrderStatus::Refunded => __('Order :code has been refunded', ['code' => $code]),
            OrderStatus::Pending => __('Order :code has been placed', ['code' => $code]),
        });
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.orders.status', with: [
            'order' => $this->order->loadMissing(['items.serials']),
            'status' => $this->status,
            'orderUrl' => OrderLinks::track($this->order),
            'warrantyUrl' => route('warranty'),
        ]);
    }
}
