<?php

namespace App\Support;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Traits\Localizable;

/**
 * Signed links sent to shoppers: the order page (guests have no account to see it otherwise) and the
 * "set your password" page of an account created at guest checkout. Built in the given locale's route.
 */
final class OrderLinks
{
    use Localizable;

    public const SET_PASSWORD_DAYS = 7;

    public static function order(Order $order, ?string $locale = null): string
    {
        return (new self)->withLocale($locale ?? app()->getLocale(),
            fn () => URL::signedRoute('checkout.complete', ['order' => $order->code]));
    }

    public static function setPassword(User $user, ?string $locale = null): string
    {
        return (new self)->withLocale($locale ?? app()->getLocale(),
            fn () => URL::temporarySignedRoute('password.setup', now()->addDays(self::SET_PASSWORD_DAYS), ['user' => $user->id]));
    }

    /** @return array<string, string> locale => signed order link, for the language switcher */
    public static function orderAlternates(Order $order): array
    {
        return collect(config('app.supported_locales'))->mapWithKeys(fn (string $l) => [$l => self::order($order, $l)])->all();
    }
}
