{{--
    Checkout (COD). Expects $lines (CartLine collection, none with an issue), $summary (CartService::summary()),
    $customer (User or null for a guest), $addresses (the customer's saved addresses, default first) and $canSaveAddress.
    expected_total carries the total shown here: if prices change before the order is placed, the shopper reviews again.
--}}
@php
    $selectedAddress = (string) old('address_id', $addresses->first()?->id ?? '');
    $newAddress = $customer ? new \App\Models\Address(['recipient_name' => $customer->name, 'phone' => $customer->phone]) : null;
    $card = 'rounded-2xl bg-white p-5 shadow-sm sm:p-6';
    $step = 'flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-sm font-semibold text-white';
@endphp

<x-app-layout :title="__('Checkout')" :noindex="true">
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <nav class="mb-4 flex items-center gap-2 text-sm text-gray-500" aria-label="{{ __('Checkout steps') }}">
            <a href="{{ route('cart.index') }}" class="hover:text-indigo-600">{{ __('Shopping cart') }}</a>
            <span aria-hidden="true">›</span>
            <span class="font-semibold text-gray-900" aria-current="step">{{ __('Checkout') }}</span>
            <span aria-hidden="true">›</span>
            <span>{{ __('Order placed') }}</span>
        </nav>
        <h1 class="mb-5 text-2xl font-bold text-gray-900">{{ __('Checkout') }}</h1>

        @if (session('error'))
            <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert" data-flash-error>{{ session('error') }}</p>
        @endif
        @if ($errors->any())
            <p class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert" data-checkout-errors>{{ __('Please check the information below.') }}</p>
        @endif

        <form method="POST" action="{{ route('checkout.store') }}" class="grid gap-6 lg:grid-cols-[1fr_24rem] lg:items-start"
              x-data="{ addressId: @js($selectedAddress), submitting: false }" @submit="submitting = true" data-checkout-form>
            @csrf
            <input type="hidden" name="expected_total" value="{{ $summary['total'] }}">

            <div class="space-y-6">
                {{-- 1. Contact --}}
                <section class="{{ $card }}" data-checkout-contact>
                    <h2 class="flex items-center gap-3 text-lg font-semibold text-gray-900"><span class="{{ $step }}">1</span>{{ __('Contact') }}</h2>
                    @if ($customer)
                        <div class="mt-4 flex items-center gap-3 rounded-xl bg-gray-50 px-4 py-3">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-100 font-semibold text-indigo-700">{{ mb_strtoupper(mb_substr($customer->name, 0, 1)) }}</span>
                            <div class="min-w-0 text-sm">
                                <p class="font-semibold text-gray-900">{{ $customer->name }}</p>
                                <p class="truncate text-gray-500">{{ $customer->email }}</p>
                            </div>
                        </div>
                        <p class="mt-2 text-xs text-gray-500">{{ __('We will send the order confirmation to this email.') }}</p>
                    @else
                        <p class="mt-2 text-sm text-gray-600">
                            {{ __('Already have an account?') }}
                            <a href="{{ route('login') }}" class="font-medium text-indigo-600 hover:text-indigo-700" data-checkout-login>{{ __('Log in') }}</a>
                            — {{ __('your cart will be kept.') }}
                        </p>
                        <div class="mt-4">
                            <x-input-label for="email" :value="__('Email')" />
                            <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email"
                                   class="mt-1 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" @error('email') aria-invalid="true" @enderror>
                            <x-input-error class="mt-1" :messages="$errors->get('email')" />
                            <p class="mt-1 text-xs text-gray-500">{{ __('We will send the order confirmation to this email.') }}</p>
                        </div>
                        <label class="mt-4 flex items-start gap-3 rounded-xl border border-gray-200 p-3 text-sm">
                            <input type="checkbox" name="create_account" value="1" @checked(old('create_account', ! old('_token'))) class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" data-create-account>
                            <span>
                                <span class="font-medium text-gray-900">{{ __('Create an account with this email') }}</span>
                                <span class="mt-0.5 block text-gray-500">{{ __('Follow your orders and check out faster next time. We will email you a link to set your password.') }}</span>
                            </span>
                        </label>
                    @endif
                </section>

                {{-- 2. Shipping address --}}
                <section class="{{ $card }}" data-checkout-address>
                    <h2 class="flex items-center gap-3 text-lg font-semibold text-gray-900"><span class="{{ $step }}">2</span>{{ __('Shipping address') }}</h2>

                    @if ($addresses->isNotEmpty())
                        <div class="mt-4 grid gap-3 sm:grid-cols-2" role="radiogroup">
                            @foreach ($addresses as $address)
                                <label class="relative flex cursor-pointer gap-3 rounded-xl border p-4 text-sm transition"
                                       :class="addressId === '{{ $address->id }}' ? 'border-indigo-500 bg-indigo-50/50 ring-1 ring-indigo-500' : 'border-gray-200 hover:border-gray-300'"
                                       data-saved-address="{{ $address->id }}">
                                    <input type="radio" name="address_id" value="{{ $address->id }}" x-model="addressId" class="mt-0.5 border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    <span class="min-w-0">
                                        <span class="flex flex-wrap items-center gap-2 font-semibold text-gray-900">
                                            {{ $address->recipient_name }}
                                            @if ($address->is_default)
                                                <span class="rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-medium text-indigo-700">{{ __('Default') }}</span>
                                            @endif
                                        </span>
                                        <span class="mt-0.5 block text-gray-600">{{ $address->phone }}</span>
                                        <span class="mt-1 block text-gray-500">{{ $address->fullAddress() }}</span>
                                    </span>
                                </label>
                            @endforeach
                            <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-dashed p-4 text-sm font-medium transition"
                                   :class="addressId === '' ? 'border-indigo-500 bg-indigo-50/50 text-indigo-700' : 'border-gray-300 text-gray-600 hover:border-gray-400'">
                                <input type="radio" name="address_id" value="" x-model="addressId" class="border-gray-300 text-indigo-600 focus:ring-indigo-500" data-new-address>
                                {{ __('Ship to a new address') }}
                            </label>
                        </div>
                        <x-input-error class="mt-1" :messages="$errors->get('address_id')" />
                    @endif

                    <fieldset class="mt-4" x-show="addressId === ''" :disabled="addressId !== ''" @if ($addresses->isNotEmpty() && $selectedAddress !== '') x-cloak @endif data-address-fields>
                        <x-shop.address-fields :address="$newAddress" />
                        @if ($canSaveAddress)
                            <label class="mt-4 flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="save_address" value="1" @checked(old('save_address', ! old('_token'))) class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" data-save-address>
                                {{ __('Save this address to my address book') }}
                            </label>
                        @endif
                    </fieldset>
                </section>

                {{-- 3. Payment --}}
                <section class="{{ $card }}" data-checkout-payment>
                    <h2 class="flex items-center gap-3 text-lg font-semibold text-gray-900"><span class="{{ $step }}">3</span>{{ __('Payment method') }}</h2>
                    <label class="mt-4 flex cursor-pointer items-start gap-3 rounded-xl border border-indigo-500 bg-indigo-50/50 p-4 text-sm ring-1 ring-indigo-500">
                        <input type="radio" name="payment_method" value="{{ \App\Enums\PaymentMethod::Cod->value }}" checked class="mt-0.5 border-gray-300 text-indigo-600 focus:ring-indigo-500">
                        <span class="flex-1">
                            <span class="font-semibold text-gray-900">{{ \App\Enums\PaymentMethod::Cod->label() }}</span>
                            <span class="mt-0.5 block text-gray-500">{{ __('Pay in cash when you receive the order. We will call you to confirm it first.') }}</span>
                        </span>
                        <svg class="h-8 w-8 shrink-0 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="2" /><circle cx="12" cy="12" r="2.5" /><path stroke-linecap="round" d="M6 9.5v5M18 9.5v5" /></svg>
                    </label>
                    <x-input-error class="mt-1" :messages="$errors->get('payment_method')" />
                </section>

                {{-- 4. Note --}}
                <section class="{{ $card }}">
                    <h2 class="flex items-center gap-3 text-lg font-semibold text-gray-900"><span class="{{ $step }}">4</span>{{ __('Order note') }} <span class="text-sm font-normal text-gray-400">({{ __('optional') }})</span></h2>
                    <textarea id="note" name="note" rows="3" maxlength="{{ \App\Http\Requests\Shop\CheckoutRequest::NOTE_MAX }}" placeholder="{{ __('e.g. Call before delivery, deliver after 5 pm...') }}"
                              class="mt-4 block w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500" aria-label="{{ __('Order note') }}">{{ old('note') }}</textarea>
                    <x-input-error class="mt-1" :messages="$errors->get('note')" />
                </section>
            </div>

            {{-- Summary --}}
            <aside class="rounded-2xl bg-white p-5 shadow-sm lg:sticky lg:top-4" data-checkout-summary>
                <div class="flex items-baseline justify-between">
                    <h2 class="text-lg font-bold text-gray-900">{{ __('Your order') }}</h2>
                    <a href="{{ route('cart.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-700">{{ __('Edit cart') }}</a>
                </div>
                <ul class="mt-4 max-h-80 divide-y divide-gray-100 overflow-y-auto">
                    @foreach ($lines as $line)
                        @php $image = $line->product->getFirstMediaUrl('images', 'thumb'); @endphp
                        <li class="flex gap-3 py-3" data-checkout-line="{{ $line->variant->id }}">
                            <span class="relative flex h-14 w-14 shrink-0 items-center justify-center rounded-lg border border-gray-100 bg-gray-50 p-1">
                                @if ($image)
                                    <img src="{{ $image }}" alt="" class="h-full w-full object-contain" loading="lazy">
                                @else
                                    <svg class="h-7 w-7 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5" /></svg>
                                @endif
                                <span class="absolute -right-2 -top-2 flex h-5 min-w-5 items-center justify-center rounded-full bg-gray-700 px-1 text-xs font-semibold text-white">{{ $line->quantity() }}</span>
                            </span>
                            <div class="min-w-0 flex-1 text-sm">
                                <p class="line-clamp-2 font-medium text-gray-900">{{ $line->product->name }}</p>
                                @if ($options = $line->variant->optionLabel())
                                    <p class="text-xs text-gray-500">{{ $options }}</p>
                                @endif
                                <p class="text-xs text-gray-500">{{ $line->quantity() }} × {{ format_vnd($line->unitPrice()) }}</p>
                            </div>
                            <p class="shrink-0 text-sm font-semibold text-gray-900">{{ format_vnd($line->lineTotal()) }}</p>
                        </li>
                    @endforeach
                </ul>

                <dl class="mt-2 space-y-3 border-t border-gray-100 pt-4 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-gray-600">{{ __('Subtotal') }}</dt>
                        <dd class="font-medium text-gray-900" data-subtotal>{{ format_vnd($summary['subtotal']) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-600">{{ __('Shipping fee') }}</dt>
                        <dd class="font-medium text-gray-900" data-shipping-fee>{{ $summary['shipping_fee'] === 0 ? __('Free') : format_vnd($summary['shipping_fee']) }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between border-t border-gray-100 pt-3">
                        <dt class="font-semibold text-gray-900">{{ __('Total') }}</dt>
                        <dd class="text-xl font-bold text-red-600" data-total>{{ format_vnd($summary['total']) }}</dd>
                    </div>
                </dl>

                <button type="submit" :disabled="submitting" data-place-order
                        class="mt-5 flex w-full items-center justify-center gap-2 rounded-xl bg-red-600 px-6 py-3 text-base font-semibold text-white shadow-sm transition hover:bg-red-700 disabled:cursor-wait disabled:opacity-70">
                    <svg x-show="submitting" x-cloak class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-30" /><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" /></svg>
                    {{ __('Place order') }}
                </button>
                <p class="mt-3 text-center text-xs text-gray-500">{{ __('You pay in cash when the order arrives.') }}</p>
            </aside>
        </form>
    </div>
</x-app-layout>
