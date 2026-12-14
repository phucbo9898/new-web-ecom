{{--
    One of the customer's orders. Expects $order (items + product media, statusHistories loaded) and
    $visibleProducts (product id => index, for products still shown in the shop).
--}}
@use('App\Enums\OrderStatus')
@php
    $steps = [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Shipping, OrderStatus::Completed];
    $reached = $order->statusHistories->mapWithKeys(fn ($h) => [$h->to_status->value => $h->created_at]);
    $reached[OrderStatus::Pending->value] ??= $order->created_at;
    $currentStep = array_search($order->status, $steps, true);
    $card = 'rounded-2xl bg-white p-4 shadow-sm sm:p-6';
    $reasonError = $errors->has('reason') || $errors->has('reason_note');
@endphp

<x-shop.account-layout :title="__('Order :code', ['code' => $order->code])">
    <div class="space-y-4">
        <div class="{{ $card }}">
            <a href="{{ route('orders.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-700">← {{ __('My orders') }}</a>
            <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-xl font-bold text-gray-900">{{ __('Order') }} <span class="font-mono" data-order-code>{{ $order->code }}</span></h1>
                    <p class="mt-1 text-sm text-gray-500">{{ __('Ordered on :date', ['date' => $order->created_at->translatedFormat('d/m/Y H:i')]) }}</p>
                </div>
                <x-shop.order-status :status="$order->status" class="text-sm" />
            </div>

            @if ($order->status === OrderStatus::Cancelled)
                <div class="mt-5 rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm" data-order-cancelled>
                    <p class="font-semibold text-gray-900">{{ __('This order was cancelled on :date.', ['date' => $order->cancelled_at?->translatedFormat('d/m/Y H:i')]) }}</p>
                    @if ($order->cancel_reason)
                        <p class="mt-1 text-gray-600">{{ __('Reason') }}: <span data-cancel-reason>{{ $order->cancelReasonLabel() }}</span></p>
                    @endif
                </div>
            @elseif ($currentStep !== false)
                <ol class="mt-6 grid grid-cols-4" data-order-timeline>
                    @foreach ($steps as $i => $step)
                        @php $done = $i <= $currentStep; @endphp
                        <li class="relative flex flex-col items-center text-center" @if ($done) data-step-done @endif>
                            @if ($i > 0)
                                <span @class(['absolute right-1/2 top-4 h-0.5 w-full -translate-y-1/2', 'bg-indigo-600' => $done, 'bg-gray-200' => ! $done]) aria-hidden="true"></span>
                            @endif
                            <span @class(['relative z-10 flex h-8 w-8 items-center justify-center rounded-full text-sm font-semibold',
                                'bg-indigo-600 text-white' => $done, 'bg-gray-100 text-gray-400 ring-4 ring-white' => ! $done])>
                                @if ($done)
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5" /></svg>
                                @else
                                    {{ $i + 1 }}
                                @endif
                            </span>
                            <span @class(['mt-2 text-xs font-medium sm:text-sm', 'text-gray-900' => $done, 'text-gray-400' => ! $done])>{{ $step->label() }}</span>
                            @if ($done && isset($reached[$step->value]))
                                <span class="text-xs text-gray-500">{{ $reached[$step->value]->translatedFormat('d/m H:i') }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif

            {{-- Actions --}}
            <div class="mt-6 flex flex-wrap gap-3 border-t border-gray-100 pt-4" x-data="{ open: @js($reasonError), reason: @js(old('reason', '')) }">
                <form method="POST" action="{{ route('orders.reorder', $order->code) }}">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700" data-reorder>
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5M20 20v-5h-5M5.5 15a7 7 0 0 0 12.6 2M18.5 9A7 7 0 0 0 5.9 7" /></svg>
                        {{ __('Buy again') }}
                    </button>
                </form>

                @if ($order->status->isCancellableByCustomer())
                    <button type="button" @click="open = true" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:border-red-300 hover:text-red-600" data-cancel-order>
                        {{ __('Cancel order') }}
                    </button>

                    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-gray-900/50 p-4 sm:items-center" @keydown.escape.window="open = false" data-cancel-dialog>
                        <form method="POST" action="{{ route('orders.cancel', $order->code) }}" @click.outside="open = false"
                              class="w-full max-w-md rounded-2xl bg-white p-5 shadow-xl" role="dialog" aria-modal="true" aria-labelledby="cancel-title">
                            @csrf
                            <h2 id="cancel-title" class="text-lg font-semibold text-gray-900">{{ __('Cancel order :code?', ['code' => $order->code]) }}</h2>
                            <p class="mt-1 text-sm text-gray-500">{{ __('Please tell us why. The products go back on sale right away.') }}</p>
                            <fieldset class="mt-4 space-y-2">
                                <legend class="sr-only">{{ __('cancellation reason') }}</legend>
                                @foreach (\App\Enums\CancelReason::options(\App\Enums\CancelReason::forCustomers()) as $value => $label)
                                    <label class="flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm"
                                           :class="reason === '{{ $value }}' ? 'border-indigo-500 bg-indigo-50/50' : 'border-gray-200'">
                                        <input type="radio" name="reason" value="{{ $value }}" x-model="reason" required class="border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </fieldset>
                            <x-input-error class="mt-1" :messages="$errors->get('reason')" />
                            <div x-show="reason === 'other'" class="mt-3">
                                <textarea name="reason_note" rows="2" maxlength="{{ \App\Http\Requests\Shop\CancelOrderRequest::NOTE_MAX }}" :required="reason === 'other'" :disabled="reason !== 'other'"
                                          placeholder="{{ __('Tell us the reason') }}" aria-label="{{ __('reason') }}"
                                          class="block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('reason_note') }}</textarea>
                            </div>
                            <x-input-error class="mt-1" :messages="$errors->get('reason_note')" />
                            <div class="mt-5 flex justify-end gap-3">
                                <button type="button" @click="open = false" class="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-900">{{ __('Keep order') }}</button>
                                <button type="submit" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700" data-confirm-cancel>{{ __('Cancel order') }}</button>
                            </div>
                        </form>
                    </div>
                @endif
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <section class="{{ $card }}">
                <h2 class="font-semibold text-gray-900">{{ __('Shipping to') }}</h2>
                <p class="mt-3 text-sm font-medium text-gray-900">{{ $order->shipping_name }} · {{ $order->shipping_phone }}</p>
                <p class="mt-1 text-sm text-gray-600" data-order-address>{{ $order->shippingAddress() }}</p>
                @if ($order->note)
                    <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-600"><span class="font-medium">{{ __('Note') }}:</span> {{ $order->note }}</p>
                @endif
            </section>
            <section class="{{ $card }}">
                <h2 class="font-semibold text-gray-900">{{ __('Payment') }}</h2>
                <p class="mt-3 text-sm font-medium text-gray-900">{{ $order->payment_method->label() }}</p>
                <p class="mt-1 text-sm text-gray-600" data-payment-status>{{ $order->payment_status->label() }}</p>
            </section>
        </div>

        <section class="{{ $card }}">
            <h2 class="font-semibold text-gray-900">{{ __('Products') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($order->items as $item)
                    @php
                        $image = $item->product?->getFirstMediaUrl('images', 'thumb');
                        $url = $item->product && $visibleProducts->has($item->product_id)
                            ? route('products.show', ['slug' => $item->product->slug, 'variant' => $item->product_variant_id]) : null;
                    @endphp
                    <li class="flex items-center gap-4 py-3" data-order-item>
                        <span class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-100 bg-gray-50 p-1">
                            @if ($image)
                                <img src="{{ $image }}" alt="" class="h-full w-full object-contain" loading="lazy">
                            @else
                                <svg class="h-8 w-8 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5" /></svg>
                            @endif
                        </span>
                        <div class="min-w-0 flex-1 text-sm">
                            @if ($url)
                                <a href="{{ $url }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ $item->product_name }}</a>
                            @else
                                <p class="font-medium text-gray-900">{{ $item->product_name }}</p>
                            @endif
                            @if ($item->variant_name)
                                <p class="text-xs text-gray-500">{{ $item->variant_name }}</p>
                            @endif
                            <p class="text-xs text-gray-500">{{ $item->quantity }} × {{ format_vnd($item->unit_price) }}
                                @if ($item->warranty_months) · {{ trans_choice(':count month warranty|:count months warranty', $item->warranty_months) }} @endif
                            </p>
                        </div>
                        <p class="shrink-0 text-sm font-semibold text-gray-900">{{ format_vnd($item->line_total) }}</p>
                    </li>
                @endforeach
            </ul>
            <dl class="mt-2 space-y-2 border-t border-gray-100 pt-4 text-sm">
                <div class="flex justify-between"><dt class="text-gray-600">{{ __('Subtotal') }}</dt><dd class="text-gray-900">{{ format_vnd($order->subtotal) }}</dd></div>
                @if ($order->discount_amount > 0)
                    <div class="flex justify-between"><dt class="text-gray-600">{{ __('Discount') }}</dt><dd class="text-green-700">−{{ format_vnd($order->discount_amount) }}</dd></div>
                @endif
                <div class="flex justify-between"><dt class="text-gray-600">{{ __('Shipping fee') }}</dt><dd class="text-gray-900">{{ $order->shipping_fee === 0 ? __('Free') : format_vnd($order->shipping_fee) }}</dd></div>
                <div class="flex items-baseline justify-between border-t border-gray-100 pt-3"><dt class="font-semibold text-gray-900">{{ __('Total') }}</dt><dd class="text-xl font-bold text-red-600" data-order-total>{{ format_vnd($order->total) }}</dd></div>
            </dl>
        </section>
    </div>
</x-shop.account-layout>
