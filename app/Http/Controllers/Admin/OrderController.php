<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\SerialStatus;
use App\Exceptions\OrderStateException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderShippingRequest;
use App\Http\Requests\Admin\OrderStatusRequest;
use App\Mail\OrderStatusChanged;
use App\Models\Order;
use App\Models\ProductSerial;
use App\Models\Setting;
use App\Services\AdminOrderService;
use App\Services\OrderService;
use App\Services\WarrantyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Orders (orders.view to look, orders.manage to change status, shipping details and IMEIs). */
class OrderController extends Controller
{
    /** How many in-stock IMEIs the "change IMEI" picker suggests per line. */
    public const SERIAL_SUGGESTIONS = 50;

    public function __construct(private AdminOrderService $list, private OrderService $orders) {}

    public function index(Request $request): View
    {
        $filters = $this->list->filters($request->query());

        return view('admin.orders.index', [
            'orders' => $this->list->list($filters),
            'counts' => $this->list->countsByStatus($filters),
            'filters' => $filters,
            'filtering' => collect($filters)->except('status')->filter()->isNotEmpty(),
        ]);
    }

    public function show(Order $order): View
    {
        $order->load([
            'user',
            'items' => fn ($q) => $q->orderBy('id')->with([
                'serials' => fn ($s) => $s->orderBy('serial_number'),
                'product' => fn ($p) => $p->with('media'),
                'variant',
            ]),
            'statusHistories.changedBy',
        ]);

        // In-stock units of each serial-tracked line's variant, for swapping a reserved IMEI.
        $swappable = collect();
        if ($order->shippingIsEditable()) {
            $variantIds = $order->items->filter(fn ($item) => $item->serials->contains('status', SerialStatus::Reserved))->pluck('product_variant_id');
            $swappable = ProductSerial::query()->whereIn('product_variant_id', $variantIds)->where('status', SerialStatus::InStock)
                ->orderBy('serial_number')->get(['product_variant_id', 'serial_number'])
                ->groupBy('product_variant_id')->map(fn ($rows) => $rows->take(self::SERIAL_SUGGESTIONS)->pluck('serial_number'));
        }

        return view('admin.orders.show', [
            'order' => $order,
            'swappable' => $swappable,
            'customerOrders' => Order::query()->where('customer_email', $order->customer_email)->count(),
        ]);
    }

    public function updateStatus(OrderStatusRequest $request, Order $order): RedirectResponse
    {
        $to = $request->target();
        $admin = $request->user('admin');

        try {
            $order = $to === OrderStatus::Cancelled
                ? $this->orders->cancel($order, $admin, $request->cancelReason(), expected: $request->expected(), note: $request->validated('note'))
                : $this->orders->advance($order, $to, $admin, $request->expected(), $request->validated('note'), $request->boolean('restock'));
        } catch (OrderStateException $e) {
            return redirect()->route('admin.orders.show', $order)->with('error', $e->getMessage());
        }

        $notified = $request->boolean('notify_customer');
        if ($notified) {
            OrderStatusChanged::notify($order);
        }

        return redirect()->route('admin.orders.show', $order)
            ->with('success', "Order {$order->code} is now {$to->label()}.".($notified ? ' The customer has been emailed.' : ''));
    }

    public function updateShipping(OrderShippingRequest $request, Order $order): RedirectResponse
    {
        try {
            $this->orders->updateShipping($order, $request->validated());
        } catch (OrderStateException $e) {
            return redirect()->route('admin.orders.show', $order)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.orders.show', $order)->with('success', 'Shipping details updated.');
    }

    public function swapSerial(Request $request, Order $order, ProductSerial $serial): RedirectResponse
    {
        $request->merge(['serial_number' => WarrantyService::normalize($request->input('serial_number'))]);
        $data = $request->validateWithBag('swap', ['serial_number' => ['required', 'string', 'max:30']]);

        try {
            $new = $this->orders->swapSerial($order, $serial, $data['serial_number']);
        } catch (OrderStateException $e) {
            return redirect()->route('admin.orders.show', $order)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.orders.show', $order)
            ->with('success', "{$serial->serial_number} replaced by {$new->serial_number}.");
    }

    /** Printable delivery note and invoice, in the order's language unless ?lang= asks for another. */
    public function invoice(Request $request, Order $order): View
    {
        $locale = in_array($request->query('lang'), config('app.supported_locales'), true) ? $request->query('lang') : $order->locale;
        app()->setLocale($locale);

        return view('admin.orders.invoice', [
            'order' => $order->load(['items' => fn ($q) => $q->orderBy('id')->with('serials')]),
            'locale' => $locale,
            'store' => [
                'name' => Setting::get('store_name', config('app.name')),
                'address' => Setting::get('store_address'),
                'phone' => Setting::get('store_phone'),
                'email' => Setting::get('store_email'),
            ],
        ]);
    }
}
