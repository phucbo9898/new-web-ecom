{{-- Order status update (App\Mail\OrderStatusChanged). Rendered in the order's locale. --}}
@use('App\Enums\OrderStatus')
@use('App\Enums\SerialStatus')
<x-mail::message>
# {{ match ($status) {
    OrderStatus::Confirmed => __('Your order has been confirmed'),
    OrderStatus::Shipping => __('Your order is on its way'),
    OrderStatus::Completed => __('Your order has been delivered'),
    OrderStatus::Cancelled => __('Your order has been cancelled'),
    OrderStatus::Refunded => __('Your order has been refunded'),
    default => __('Thank you for your order!'),
} }}

{{ __('Hello :name,', ['name' => $order->shipping_name]) }}

@switch ($status)
@case (OrderStatus::Confirmed)
{{ __('We have confirmed order :code and are preparing it for shipping.', ['code' => $order->code]) }}
@break
@case (OrderStatus::Shipping)
{{ __('Order :code has left our warehouse and is on its way to :address.', ['code' => $order->code, 'address' => $order->shippingAddress()]) }}
@if ($order->payment_method === \App\Enums\PaymentMethod::Cod && $order->payment_status !== \App\Enums\PaymentStatus::Paid)

{{ __('Please have :amount ready when the order arrives.', ['amount' => format_vnd($order->total)]) }}
@endif
@break
@case (OrderStatus::Completed)
{{ __('Order :code has been delivered. Thank you for shopping with us!', ['code' => $order->code]) }}
@break
@case (OrderStatus::Cancelled)
{{ __('Order :code has been cancelled.', ['code' => $order->code]) }}
@if ($order->cancel_reason)

**{{ __('Reason') }}:** {{ $order->cancelReasonLabel() }}
@endif
@break
@case (OrderStatus::Refunded)
{{ __('We have received the products of order :code back and refunded :amount.', ['code' => $order->code, 'amount' => format_vnd($order->total)]) }}
@break
@endswitch

<x-mail::table>
| {{ __('Product') }} | {{ __('Qty') }} | {{ __('Amount') }} |
|:--|:-:|--:|
@foreach ($order->items as $item)
| {{ $item->product_name }}@if ($item->variant_name) ({{ $item->variant_name }})@endif @if (in_array($status, [OrderStatus::Shipping, OrderStatus::Completed], true) && ($imeis = $item->serials->where('status', SerialStatus::Sold)->pluck('serial_number'))->isNotEmpty())<br>IMEI: {{ $imeis->implode(', ') }}@endif | {{ $item->quantity }} | {{ format_vnd($item->line_total) }} |
@endforeach
| **{{ __('Total') }}** | | **{{ format_vnd($order->total) }}** |
</x-mail::table>

<x-mail::button :url="$orderUrl">
{{ __('View your order') }}
</x-mail::button>

@if ($status === OrderStatus::Completed && $order->items->contains(fn ($item) => $item->serials->isNotEmpty()))
{{ __('You can check the warranty of your devices at any time by IMEI/serial number:') }} [{{ __('Warranty lookup') }}]({{ $warrantyUrl }})
@endif

{{ __('Thanks,') }}<br>
{{ config('app.name') }}
</x-mail::message>
