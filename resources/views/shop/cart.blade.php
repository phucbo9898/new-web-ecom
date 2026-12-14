{{--
    Cart page. Expects $lines (Collection of App\Support\CartLine) and $summary (CartService::summary()).
    Lines with an issue (hidden product, out of stock, not enough stock) are left out of the totals and block checkout.
--}}
@php
    $toFreeShipping = $summary['free_shipping_threshold'] - $summary['subtotal'];
@endphp

<x-app-layout :title="__('Shopping cart')" :noindex="true">
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">{{ __('Shopping cart') }}</h1>
                @if ($lines->isNotEmpty())
                    <p class="mt-1 text-sm text-gray-500" data-cart-total-count>{{ trans_choice(':count item|:count items', $summary['count'], ['count' => $summary['count']]) }}</p>
                @endif
            </div>
            @if ($lines->isNotEmpty())
                <form method="POST" action="{{ route('cart.clear') }}" x-data @submit="if (! confirm(@js(__('Remove every product from your cart?')))) $event.preventDefault()">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm font-medium text-gray-500 hover:text-red-600" data-cart-clear>{{ __('Empty cart') }}</button>
                </form>
            @endif
        </div>

        @if ($lines->isEmpty())
            <div class="flex flex-col items-center rounded-2xl bg-white px-6 py-16 text-center shadow-sm" data-cart-empty>
                <span class="flex h-20 w-20 items-center justify-center rounded-full bg-indigo-50 text-indigo-500">
                    <svg class="h-10 w-10" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2.3 2.3c-.6.6-.2 1.7.7 1.7H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-8 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0z" /></svg>
                </span>
                <h2 class="mt-5 text-lg font-semibold text-gray-900">{{ __('Your cart is empty') }}</h2>
                <p class="mt-1 max-w-sm text-sm text-gray-500">{{ __('Find a phone, laptop or accessory you like and add it to your cart.') }}</p>
                <a href="{{ route('products.index') }}" class="mt-6 rounded-xl bg-indigo-600 px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700">{{ __('Continue shopping') }}</a>
            </div>
        @else
            <div class="grid gap-6 lg:grid-cols-[1fr_22rem] lg:items-start">
                {{-- Lines --}}
                <ul class="divide-y divide-gray-100 rounded-2xl bg-white shadow-sm" data-cart-lines>
                    @foreach ($lines as $line)
                        @php
                            $issue = $line->issue();
                            $image = $line->product->getFirstMediaUrl('images', 'thumb');
                            $url = $line->url();
                        @endphp
                        <li @class(['flex gap-4 p-4 sm:p-5', 'bg-red-50/40' => $issue]) data-cart-line="{{ $line->item->id }}" @if ($issue) data-issue="{{ $issue }}" @endif>
                            <a @if ($url) href="{{ $url }}" @endif class="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-100 bg-gray-50 p-1 sm:h-24 sm:w-24">
                                @if ($image)
                                    <img src="{{ $image }}" alt="{{ $line->product->name }}" @class(['h-full w-full object-contain', 'opacity-50 grayscale' => $issue === 'unavailable']) loading="lazy">
                                @else
                                    <svg class="h-10 w-10 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5" /><path stroke-linecap="round" d="M10.5 18.5h3" /></svg>
                                @endif
                            </a>

                            <div class="flex min-w-0 flex-1 flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0">
                                    @if ($url)
                                        <a href="{{ $url }}" class="line-clamp-2 font-semibold text-gray-900 hover:text-indigo-600">{{ $line->product->name }}</a>
                                    @else
                                        <p class="line-clamp-2 font-semibold text-gray-500">{{ $line->product->name }}</p>
                                    @endif
                                    @if ($options = $line->variant->optionLabel())
                                        <p class="mt-0.5 text-sm text-gray-500">{{ $options }}</p>
                                    @endif
                                    <p class="mt-1 flex flex-wrap items-baseline gap-x-2 text-sm">
                                        <span class="font-semibold text-red-600">{{ format_vnd($line->unitPrice()) }}</span>
                                        @if ($line->variant->compare_at_price > $line->unitPrice())
                                            <span class="text-gray-400 line-through">{{ format_vnd($line->variant->compare_at_price) }}</span>
                                        @endif
                                    </p>
                                    @if ($issue)
                                        <p @class(['mt-2 flex items-center gap-1.5 text-sm font-medium', 'text-red-600' => $issue !== 'not_enough_stock', 'text-amber-700' => $issue === 'not_enough_stock']) data-line-issue>
                                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" d="M12 8v5m0 3.5v.01" /><circle cx="12" cy="12" r="9" /></svg>
                                            {{ $line->issueMessage() }}
                                        </p>
                                    @endif
                                </div>

                                <div class="flex items-center justify-between gap-4 sm:flex-col sm:items-end">
                                    @if ($issue !== 'unavailable' && $issue !== 'out_of_stock')
                                        <form method="POST" action="{{ route('cart.update', $line->item->id) }}" class="inline-flex items-center rounded-lg border border-gray-300 bg-white"
                                              x-data="{ qty: {{ $line->quantity() }}, max: {{ $line->maxQuantity() }}, save(value) { this.qty = value; this.$nextTick(() => this.$root.requestSubmit()) } }">
                                            @csrf
                                            @method('PATCH')
                                            <button type="button" @click="save(qty - 1)" :disabled="qty <= 1" aria-label="{{ __('Decrease quantity') }}"
                                                    class="px-3 py-1.5 text-gray-600 hover:text-indigo-600 disabled:opacity-40">−</button>
                                            <input type="number" name="quantity" min="1" max="{{ $line->maxQuantity() }}" value="{{ $line->quantity() }}" x-model.number="qty"
                                                   @change="save(Math.min(Math.max(1, parseInt(qty) || 1), max))" aria-label="{{ __('Quantity') }}"
                                                   class="w-12 border-0 p-0 text-center text-sm font-semibold focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                            <button type="button" @click="save(qty + 1)" :disabled="qty >= max" aria-label="{{ __('Increase quantity') }}"
                                                    class="px-3 py-1.5 text-gray-600 hover:text-indigo-600 disabled:opacity-40">+</button>
                                        </form>
                                    @else
                                        <span class="text-sm text-gray-500">{{ __('Quantity') }}: {{ $line->quantity() }}</span>
                                    @endif

                                    <div class="flex items-center gap-4">
                                        <span @class(['whitespace-nowrap font-semibold', 'text-gray-900' => ! $issue, 'text-gray-400 line-through' => $issue]) data-line-total>{{ format_vnd($line->lineTotal()) }}</span>
                                        <form method="POST" action="{{ route('cart.destroy', $line->item->id) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-md p-1.5 text-gray-400 hover:bg-red-50 hover:text-red-600" aria-label="{{ __('Remove') }}" title="{{ __('Remove') }}" data-line-remove>
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M10 11v6M14 11v6M5 7l1 12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2l1-12M9 7V4h6v3" /></svg>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Summary --}}
                <aside class="rounded-2xl bg-white p-5 shadow-sm lg:sticky lg:top-4" data-cart-summary>
                    <h2 class="text-lg font-bold text-gray-900">{{ __('Order summary') }}</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between">
                            <dt class="text-gray-600">{{ __('Subtotal') }}</dt>
                            <dd class="font-medium text-gray-900" data-subtotal>{{ format_vnd($summary['subtotal']) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-gray-600">{{ __('Shipping fee') }}</dt>
                            <dd class="font-medium text-gray-900" data-shipping-fee>{{ $summary['subtotal'] > 0 && $summary['shipping_fee'] === 0 ? __('Free') : format_vnd($summary['shipping_fee']) }}</dd>
                        </div>
                        @if ($summary['free_shipping_threshold'] > 0 && $summary['subtotal'] > 0 && $toFreeShipping > 0)
                            <p class="rounded-lg bg-indigo-50 px-3 py-2 text-xs text-indigo-700" data-free-shipping-hint>
                                {{ __('Buy :amount more to get free shipping.', ['amount' => format_vnd($toFreeShipping)]) }}
                            </p>
                        @endif
                        <div class="flex items-baseline justify-between border-t border-gray-100 pt-3">
                            <dt class="font-semibold text-gray-900">{{ __('Total') }}</dt>
                            <dd class="text-xl font-bold text-red-600" data-total>{{ format_vnd($summary['total']) }}</dd>
                        </div>
                    </dl>

                    @if ($summary['has_issues'])
                        <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800" data-cart-has-issues>
                            {{ __('Some products can no longer be bought as they are. Update or remove them to check out.') }}
                        </p>
                    @endif

                    @if ($summary['has_issues'])
                        <button type="button" disabled data-checkout
                                class="mt-5 w-full rounded-xl bg-red-600 px-6 py-3 text-base font-semibold text-white shadow-sm disabled:cursor-not-allowed disabled:opacity-60">
                            {{ __('Proceed to checkout') }}
                        </button>
                    @else
                        <a href="{{ route('checkout.index') }}" data-checkout
                           class="mt-5 block w-full rounded-xl bg-red-600 px-6 py-3 text-center text-base font-semibold text-white shadow-sm transition hover:bg-red-700">
                            {{ __('Proceed to checkout') }}
                        </a>
                    @endif
                    <a href="{{ route('products.index') }}" class="mt-3 block text-center text-sm font-medium text-indigo-600 hover:text-indigo-700">{{ __('Continue shopping') }}</a>
                </aside>
            </div>
        @endif
    </div>
</x-app-layout>
