<?php

namespace App\Services;

use App\Exceptions\CheckoutException;
use App\Mail\OrderPlaced;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Checkout of the current cart (COD). A customer ships to a saved address or a new one (optionally
 * saved to the address book). A guest gives an email; with consent an account without a password is
 * created for it (never logged in), and the order email carries a signed link to set the password.
 */
class CheckoutService
{
    public const SHIPPING_FIELDS = ['recipient_name', 'phone', 'province', 'ward', 'address_line'];

    public function __construct(
        private OrderService $orders,
        private AddressService $addresses,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated CheckoutRequest input
     *
     * @throws CheckoutException
     */
    public function place(Cart $cart, array $data, ?User $customer): Order
    {
        [$order, $newAccount] = DB::transaction(function () use ($cart, $data, $customer) {
            $newAccount = null;

            if ($customer) {
                $email = $customer->email;
                $shipping = $this->customerShipping($customer, $data);
            } else {
                $email = $data['email'];
                $shipping = collect($data)->only(self::SHIPPING_FIELDS)->all();
                if (! empty($data['create_account'])) {
                    $newAccount = $this->createGuestAccount($email, $shipping);
                }
            }

            $order = $this->orders->placeCodOrder(
                $cart, $shipping, $email, $customer ?? $newAccount, $data['note'] ?? null,
                isset($data['expected_total']) ? (int) $data['expected_total'] : null,
            );

            return [$order, $newAccount];
        });

        Mail::to($order->customer_email)->locale($order->locale)->queue(new OrderPlaced($order, $newAccount));

        return $order;
    }

    /** @return array<string, string> */
    private function customerShipping(User $customer, array $data): array
    {
        if (! empty($data['address_id'])) {
            $address = $customer->addresses()->findOrFail($data['address_id']);

            return $address->only(self::SHIPPING_FIELDS);
        }

        $shipping = collect($data)->only(self::SHIPPING_FIELDS)->all();
        if (! empty($data['save_address']) && $this->addresses->canAdd($customer)) {
            $this->addresses->create($customer, $shipping);
        }

        return $shipping;
    }

    /** No password and unverified until the customer follows the link in the order email. */
    private function createGuestAccount(string $email, array $shipping): User
    {
        $user = User::query()->create([
            'name' => $shipping['recipient_name'],
            'email' => $email,
            'phone' => $shipping['phone'],
            'password' => null,
            'locale' => app()->getLocale(),
        ]);
        $this->addresses->create($user, [...$shipping, 'is_default' => true]);

        return $user;
    }
}
