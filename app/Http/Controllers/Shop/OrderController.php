<?php

namespace App\Http\Controllers\Shop;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\CancelOrderRequest;
use App\Mail\OrderStatusChanged;
use App\Models\Order;
use App\Models\Product;
use App\Services\CustomerOrderService;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/** The customer's orders (account area): history, details, cancelling a pending order, buying again. */
class OrderController extends Controller
{
    public function __construct(private CustomerOrderService $orders) {}

    public function index(Request $request): View
    {
        $status = OrderStatus::tryFrom((string) $request->query('status'));

        return view('shop.account.orders.index', [
            'orders' => $this->orders->list($request->user(), $status),
            'status' => $status,
            'counts' => $this->orders->countsByStatus($request->user()),
        ]);
    }

    public function show(Request $request, string $order): View
    {
        $order = $this->find($request, $order);
        $order->load([
            'items' => fn ($q) => $q->orderBy('id')->with(['product' => fn ($p) => $p->with('media')]),
            'statusHistories',
        ]);

        // Products still shown in the shop get a link back to their page.
        $visible = Product::query()->visible()->whereKey($order->items->pluck('product_id')->filter()->all())->pluck('id')->flip();

        return view('shop.account.orders.show', ['order' => $order, 'visibleProducts' => $visible]);
    }

    public function cancel(CancelOrderRequest $request, OrderService $service, string $order): RedirectResponse
    {
        $order = $this->find($request, $order);

        try {
            $cancelled = $service->cancel($order, $request->user(), $request->storedReason(), byCustomer: true);
        } catch (InvalidArgumentException) {
            return redirect()->route('orders.show', $order->code)
                ->with('error', __('This order can no longer be cancelled. Please contact us if you need help.'));
        }

        OrderStatusChanged::notify($cancelled);

        return redirect()->route('orders.show', $order->code)->with('status', __('Your order has been cancelled.'));
    }

    public function reorder(Request $request, string $order): RedirectResponse
    {
        ['added' => $added, 'skipped' => $skipped] = $this->orders->reorder($this->find($request, $order));

        $text = match (true) {
            $added === 0 => __('None of these products can be bought right now.'),
            $skipped === 0 => trans_choice('Added :count product to your cart.|Added :count products to your cart.', $added),
            default => trans_choice('Added :count product to your cart.|Added :count products to your cart.', $added)
                .' '.trans_choice(':count product is no longer available.|:count products are no longer available.', $skipped),
        };
        $level = $added === 0 ? 'error' : ($skipped === 0 ? 'success' : 'warning');

        return redirect()->route('cart.index')->with('cart_message', ['level' => $level, 'text' => $text]);
    }

    private function find(Request $request, string $code): Order
    {
        return $this->orders->find($request->user(), $code) ?? abort(404);
    }
}
