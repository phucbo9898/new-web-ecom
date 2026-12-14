<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\AddToCartRequest;
use App\Http\Requests\Shop\UpdateCartItemRequest;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Support\CartOutcome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The cart page and its changes. Changes answer JSON to the Alpine store `$store.cart` (fetch with
 * Accept: application/json) and redirect back with a `cart_message` flash to plain form posts.
 */
class CartController extends Controller
{
    public function __construct(private CartService $cart) {}

    public function index(): View
    {
        $lines = $this->cart->lines();

        return view('shop.cart', ['lines' => $lines, 'summary' => $this->cart->summary($lines)]);
    }

    public function store(AddToCartRequest $request): JsonResponse|RedirectResponse
    {
        $variant = ProductVariant::query()->findOrFail($request->integer('variant_id'));
        $outcome = $this->cart->add($variant, $request->integer('quantity', 1));
        $buyNow = $request->boolean('buy_now') && $outcome->result->ok();

        return $this->respond($request, $outcome, $buyNow ? route('cart.index') : null);
    }

    public function update(UpdateCartItemRequest $request, int $item): JsonResponse|RedirectResponse
    {
        return $this->respond($request, $this->cart->update($this->item($item), $request->integer('quantity')), route('cart.index'));
    }

    public function destroy(Request $request, int $item): JsonResponse|RedirectResponse
    {
        return $this->respond($request, $this->cart->remove($this->item($item)), route('cart.index'));
    }

    public function clear(Request $request): RedirectResponse
    {
        $this->cart->clear();

        return redirect()->route('cart.index')->with('cart_message', ['level' => 'success', 'text' => __('Your cart is now empty.')]);
    }

    private function item(int $id): CartItem
    {
        return $this->cart->findItem($id) ?? abort(404);
    }

    private function respond(Request $request, CartOutcome $outcome, ?string $redirect = null): JsonResponse|RedirectResponse
    {
        $result = $outcome->result;

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $result->ok(),
                'result' => $result->value,
                'level' => $result->level(),
                'message' => $outcome->message(),
                'quantity' => $outcome->quantity,
                'count' => $this->cart->count(),
                'redirect' => $redirect,
            ], $result->ok() ? 200 : 422);
        }

        $flash = ['level' => $result->level(), 'text' => $outcome->message()];

        return ($redirect ? redirect($redirect) : back(fallback: route('cart.index')))->with('cart_message', $flash);
    }
}
