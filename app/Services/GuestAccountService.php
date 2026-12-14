<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Accounts created at guest checkout. Setting a password from the signed link in the order email,
 * or through "forgot password", proves the customer owns the email: it is marked verified and the
 * guest orders placed with it are attached to the account.
 */
class GuestAccountService
{
    public function hasPassword(User $user): bool
    {
        return $user->getAuthPassword() !== null;
    }

    public function setPassword(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            $this->claim($user);
        });
    }

    /** Mark the email verified and attach guest orders placed with it. Returns how many were attached. */
    public function claim(User $user): int
    {
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return Order::query()->whereNull('user_id')->where('customer_email', $user->email)->update(['user_id' => $user->id]);
    }
}
