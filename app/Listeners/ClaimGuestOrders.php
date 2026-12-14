<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\GuestAccountService;
use Illuminate\Auth\Events\PasswordReset;

/** A password reset proves the customer owns the email: attach their guest orders to the account. */
class ClaimGuestOrders
{
    public function __construct(private GuestAccountService $accounts) {}

    public function handle(PasswordReset $event): void
    {
        if ($event->user instanceof User) {
            $this->accounts->claim($event->user);
        }
    }
}
