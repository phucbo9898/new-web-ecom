{{--
    Thank-you / order page after checkout. Opened from a signed link (guests, emails) or by the order's customer.
    Expects $order (with items), $awaitingPassword (guest account created, no password yet) and $alternateUrls (signed links per locale).
--}}
@php $card = 'rounded-2xl bg-white p-5 shadow-sm sm:p-6'; @endphp

<x-app-layout :title="__('Order :code', ['code' => $order->code])" :noindex="true" :alternate-urls="$alternateUrls">
    <div class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="{{ $card }} text-center" data-order-complete>
            <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-green-100 text-green-600">
                <svg class="h-9 w-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5" /></svg>
            </span>
            <h1 class="mt-4 text-2xl font-bold text-gray-900">{{ __('Thank you for your order!') }}</h1>
            <p class="mt-2 text-gray-600">
                {{ __('Order code') }}: <span class="font-mono text-lg font-semibold text-indigo-700" data-order-code>{{ $order->code }}</span>
            </p>
            <p class="mx-auto mt-2 max-w-lg text-sm text-gray-500">
                {{ __('We have sent the confirmation to :email and will call :phone to confirm the order soon.', ['email' => $order->customer_email, 'phone' => $order->shipping_phone]) }}
            </p>
            <span class="mt-4 inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3 py-1 text-sm font-medium text-amber-700" data-order-status>
                <span class="h-2 w-2 rounded-full bg-amber-500"></span>{{ $order->status->label() }}
            </span>

            @if ($awaitingPassword)
                <p class="mx-auto mt-5 max-w-lg rounded-xl bg-indigo-50 px-4 py-3 text-sm text-indigo-800" data-set-password-hint>
                    {{ __('We created an account for :email. Open the link in the order email to set your password and follow your orders.', ['email' => $order->customer_email]) }}
                </p>
            @endif
        </div>

        <div class="mt-6 grid gap-6 md:grid-cols-2">
            <section class="{{ $card }}">
                <h2 class="font-semibold text-gray-900">{{ __('Shipping to') }}</h2>
                <p class="mt-3 text-sm font-medium text-gray-900">{{ $order->shipping_name }} · {{ $order->shipping_phone }}</p>
                <p class="mt-1 text-sm text-gray-600" data-order-address>{{ $order->shippingAddress() }}</p>
                @if ($order->note)
                    <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600"><span class="font-medium">{{ __('Note') }}:</span> {{ $order->note }}</p>
                @endif
            </section>
            <section class="{{ $card }}">
                <h2 class="font-semibold text-gray-900">{{ __('Payment method') }}</h2>
                <p class="mt-3 text-sm font-medium text-gray-900">{{ $order->payment_method->label() }}</p>
                <p class="mt-1 text-sm text-gray-600">{{ __('Please have :amount ready when the order arrives.', ['amount' => format_vnd($order->total)]) }}</p>
                <p class="mt-3 text-xs text-gray-500">{{ __('Ordered on :date', ['date' => $order->created_at->translatedFormat('d/m/Y H:i')]) }}</p>
            </section>
        </div>

        <section class="{{ $card }} mt-6">
            <h2 class="font-semibold text-gray-900">{{ __('Products') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($order->items as $item)
                    <li class="flex items-start justify-between gap-4 py-3 text-sm" data-order-item>
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900">{{ $item->product_name }}</p>
                            @if ($item->variant_name)
                                <p class="text-xs text-gray-500">{{ $item->variant_name }}</p>
                            @endif
                            <p class="text-xs text-gray-500">{{ $item->quantity }} × {{ format_vnd($item->unit_price) }}</p>
                        </div>
                        <p class="shrink-0 font-semibold text-gray-900">{{ format_vnd($item->line_total) }}</p>
                    </li>
                @endforeach
            </ul>
            <dl class="mt-2 space-y-2 border-t border-gray-100 pt-4 text-sm">
                <div class="flex justify-between"><dt class="text-gray-600">{{ __('Subtotal') }}</dt><dd class="text-gray-900">{{ format_vnd($order->subtotal) }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">{{ __('Shipping fee') }}</dt><dd class="text-gray-900">{{ $order->shipping_fee === 0 ? __('Free') : format_vnd($order->shipping_fee) }}</dd></div>
                <div class="flex items-baseline justify-between border-t border-gray-100 pt-3"><dt class="font-semibold text-gray-900">{{ __('Total') }}</dt><dd class="text-xl font-bold text-red-600" data-order-total>{{ format_vnd($order->total) }}</dd></div>
            </dl>
        </section>

        <div class="mt-6 flex flex-wrap justify-center gap-3">
            @if (Auth::guard('web')->id() && Auth::guard('web')->id() === $order->user_id)
                <a href="{{ route('orders.show', $order->code) }}" class="inline-block rounded-xl border border-indigo-200 bg-white px-6 py-3 text-sm font-semibold text-indigo-700 shadow-sm hover:border-indigo-400" data-order-details-link>{{ __('View order details') }}</a>
            @endif
            <a href="{{ route('products.index') }}" class="inline-block rounded-xl bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700">{{ __('Continue shopping') }}</a>
        </div>
    </div>
</x-app-layout>
