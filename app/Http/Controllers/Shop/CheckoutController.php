<?php

namespace App\Http\Controllers\Shop;

use App\Exceptions\CheckoutException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\CheckoutRequest;
use App\Models\Order;
use App\Models\User;
use App\Services\AddressService;
use App\Services\CartService;
use App\Services\CheckoutService;
use App\Support\OrderLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Checkout (COD) for customers and guests, and the thank-you page. The thank-you page opens from
 * a signed link (guests, emails) or for the customer who owns the order.
 */
class CheckoutController extends Controller
{
    /** Orders a guest IP may place per hour (anti-spam). */
    public const MAX_GUEST_ORDERS_PER_HOUR = 5;

    public function __construct(private CartService $cart) {}

    public function index(Request $request, AddressService $addresses): View|RedirectResponse
    {
        $lines = $this->cart->lines();
        $summary = $this->cart->summary($lines);
        if ($redirect = $this->blocked($summary)) {
            return $redirect;
        }

        $customer = $this->customer();
        if (! $customer) {
            // "Log in" from the checkout page comes back here.
            $request->session()->put('url.intended', route('checkout.index'));
        }

        return view('shop.checkout.index', [
            'lines' => $lines,
            'summary' => $summary,
            'customer' => $customer,
            'addresses' => $customer ? $customer->addresses()->orderByDesc('is_default')->latest('id')->get() : collect(),
            'canSaveAddress' => $customer && $addresses->canAdd($customer),
        ]);
    }

    public function store(CheckoutRequest $request, CheckoutService $checkout): RedirectResponse
    {
        $customer = $this->customer();
        $limiterKey = 'guest-orders:'.$request->ip();
        if (! $customer && RateLimiter::tooManyAttempts($limiterKey, self::MAX_GUEST_ORDERS_PER_HOUR)) {
            return back()->withInput()->with('error', __('Too many orders from this connection. Please try again later or log in.'));
        }

        $cart = $this->cart->cart();
        if (! $cart) {
            return $this->toCart(__('Your cart is empty.'));
        }

        try {
            $order = $checkout->place($cart, $request->validated(), $customer);
        } catch (CheckoutException $e) {
            return $e->backToCart
                ? $this->toCart($e->getMessage())
                : redirect()->route('checkout.index')->withInput()->with('error', $e->getMessage());
        }

        if (! $customer) {
            RateLimiter::hit($limiterKey, 3600);
        }

        return redirect()->to(OrderLinks::order($order))->with('order_placed', true);
    }

    public function complete(Request $request, Order $order): View
    {
        $customer = $this->customer();
        abort_unless($request->hasValidSignature() || ($customer && $order->user_id === $customer->id), 403);

        $order->load('items');
        $newAccount = ! $customer && $order->user_id
            && User::query()->whereKey($order->user_id)->whereNull('password')->exists();

        return view('shop.checkout.complete', [
            'order' => $order,
            'awaitingPassword' => $newAccount,
            'alternateUrls' => OrderLinks::orderAlternates($order),
        ]);
    }

    /** Send the shopper back to the cart when there is nothing to buy or a line has an issue. */
    private function blocked(array $summary): ?RedirectResponse
    {
        if ($summary['count'] === 0) {
            return $this->toCart(__('Your cart is empty.'));
        }
        if ($summary['has_issues']) {
            return $this->toCart(__('Some products can no longer be bought as they are. Update or remove them to check out.'));
        }

        return null;
    }

    private function toCart(string $message): RedirectResponse
    {
        return redirect()->route('cart.index')->with('cart_message', ['level' => 'warning', 'text' => $message]);
    }

    private function customer(): ?User
    {
        $user = Auth::guard('web')->user();

        return $user instanceof User ? $user : null;
    }
}
