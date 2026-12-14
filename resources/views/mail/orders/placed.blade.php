{{-- Order confirmation (App\Mail\OrderPlaced). Rendered in the order's locale. --}}
<x-mail::message>
# {{ __('Thank you for your order!') }}

{{ __('Hello :name, we have received your order :code and will call you to confirm it soon.', ['name' => $order->shipping_name, 'code' => $order->code]) }}

<x-mail::table>
| {{ __('Product') }} | {{ __('Qty') }} | {{ __('Amount') }} |
|:--|:-:|--:|
@foreach ($order->items as $item)
| {{ $item->product_name }}@if ($item->variant_name) ({{ $item->variant_name }})@endif | {{ $item->quantity }} | {{ format_vnd($item->line_total) }} |
@endforeach
| {{ __('Subtotal') }} | | {{ format_vnd($order->subtotal) }} |
| {{ __('Shipping fee') }} | | {{ $order->shipping_fee === 0 ? __('Free') : format_vnd($order->shipping_fee) }} |
| **{{ __('Total') }}** | | **{{ format_vnd($order->total) }}** |
</x-mail::table>

**{{ __('Payment method') }}:** {{ $order->payment_method->label() }} — {{ __('please have :amount ready when the order arrives.', ['amount' => format_vnd($order->total)]) }}

**{{ __('Shipping to') }}:** {{ $order->shipping_name }}, {{ $order->shipping_phone }}<br>
{{ $order->shippingAddress() }}

@if ($order->note)
**{{ __('Note') }}:** {{ $order->note }}
@endif

<x-mail::button :url="$orderUrl">
{{ __('View your order') }}
</x-mail::button>

@if ($setPasswordUrl)
<x-mail::panel>
{{ __('We created an account for :email so you can follow your orders. Set a password to sign in (this link is valid for :days days):', ['email' => $order->customer_email, 'days' => $setPasswordDays]) }}

[{{ __('Set your password') }}]({{ $setPasswordUrl }})
</x-mail::panel>
@endif

{{ __('Thanks,') }}<br>
{{ config('app.name') }}
</x-mail::message>
