@php
    $defaultAddress = Auth::user()->defaultAddress;
    $lastOrder = Auth::user()->orders()->latest('id')->first();
@endphp

<x-shop.account-layout :title="__('My account')">
    <div class="rounded-2xl bg-white p-4 shadow-sm sm:p-6">
        <h1 class="text-xl font-bold text-gray-900">{{ __('Hello, :name', ['name' => Auth::user()->name]) }}</h1>
        <p class="mt-1 text-sm text-gray-500">{{ __('Manage your orders, addresses and account details.') }}</p>

        <div class="mt-6 grid gap-4 sm:grid-cols-3">
            <a href="{{ route('orders.index') }}" class="rounded-xl border border-gray-200 p-5 transition hover:border-indigo-300 hover:shadow-sm" data-dashboard-orders>
                <p class="font-semibold text-gray-900">{{ __('My orders') }}</p>
                @if ($lastOrder)
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-500">{{ __('Latest:') }} <span class="font-mono text-gray-700">{{ $lastOrder->code }}</span> <x-shop.order-status :status="$lastOrder->status" /></p>
                @else
                    <p class="mt-1 text-sm text-gray-500">{{ __('You have not placed any orders yet.') }}</p>
                @endif
            </a>
            <a href="{{ route('addresses.index') }}" class="rounded-xl border border-gray-200 p-5 transition hover:border-indigo-300 hover:shadow-sm" data-dashboard-addresses>
                <p class="font-semibold text-gray-900">{{ __('Address book') }}</p>
                <p class="mt-1 line-clamp-2 text-sm text-gray-500">{{ $defaultAddress?->fullAddress() ?? __('You have no saved addresses yet.') }}</p>
            </a>
            <a href="{{ route('profile.edit') }}" class="rounded-xl border border-gray-200 p-5 transition hover:border-indigo-300 hover:shadow-sm">
                <p class="font-semibold text-gray-900">{{ __('Profile') }}</p>
                <p class="mt-1 text-sm text-gray-500">{{ __('Update your name, email and password.') }}</p>
            </a>
        </div>
    </div>
</x-shop.account-layout>
