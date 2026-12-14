<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\User;
use App\Services\GuestAccountService;
use App\Support\OrderLinks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Order confirmation, sent (queued) in the order's language. Carries a signed link to the order page
 * and, for an account created at guest checkout that still has no password, a link to set one.
 */
class OrderPlaced extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order, public ?User $newAccount = null)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Order :code has been placed', ['code' => $this->order->code]));
    }

    public function content(): Content
    {
        $setPassword = $this->newAccount && ! app(GuestAccountService::class)->hasPassword($this->newAccount);

        return new Content(markdown: 'mail.orders.placed', with: [
            'order' => $this->order->loadMissing('items'),
            'orderUrl' => OrderLinks::order($this->order),
            'setPasswordUrl' => $setPassword ? OrderLinks::setPassword($this->newAccount) : null,
            'setPasswordDays' => OrderLinks::SET_PASSWORD_DAYS,
        ]);
    }
}
