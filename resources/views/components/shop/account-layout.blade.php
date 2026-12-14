{{-- Account area page: shop layout with the account menu on the left. $title is the page heading. --}}
@props(['title'])
@php
    $links = [
        ['route' => 'dashboard', 'label' => __('My account'), 'icon' => 'M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10'],
        ['route' => 'orders.*', 'href' => route('orders.index'), 'label' => __('My orders'), 'icon' => 'M6 7h12l-1 13H7L6 7zm3 0V5a3 3 0 0 1 6 0v2'],
        ['route' => 'addresses.*', 'href' => route('addresses.index'), 'label' => __('Address book'), 'icon' => 'M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z'],
        ['route' => 'profile.edit', 'label' => __('Profile'), 'icon' => 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0zM4 21a8 8 0 0 1 16 0'],
    ];
@endphp

<x-app-layout :title="$title" :noindex="true">
    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <div class="grid gap-6 lg:grid-cols-[15rem_1fr] lg:items-start">
            <nav class="rounded-2xl bg-white p-3 shadow-sm" aria-label="{{ __('My account') }}" data-account-nav>
                <div class="flex items-center gap-3 border-b border-gray-100 px-2 pb-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-100 font-semibold text-indigo-700">
                        {{ mb_strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}
                    </span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-gray-900">{{ Auth::user()->name }}</p>
                        <p class="truncate text-xs text-gray-500">{{ Auth::user()->email }}</p>
                    </div>
                </div>
                <ul class="mt-2 grid grid-cols-4 gap-1 lg:flex lg:flex-col">
                    @foreach ($links as $link)
                        @php $active = route_is($link['route']); @endphp
                        <li>
                            <a href="{{ $link['href'] ?? route($link['route']) }}" @if ($active) aria-current="page" @endif
                               @class(['flex h-full flex-col items-center gap-1 rounded-lg px-2 py-2 text-center text-xs font-medium transition sm:text-sm lg:flex-row lg:gap-3 lg:px-3 lg:text-left',
                                   'bg-indigo-50 text-indigo-700' => $active, 'text-gray-600 hover:bg-gray-50 hover:text-gray-900' => ! $active])>
                                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $link['icon'] }}" /></svg>
                                {{ $link['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="min-w-0">
                @if (session('status') && ! in_array(session('status'), ['profile-updated', 'password-updated', 'verification-link-sent'], true))
                    <p class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800" role="status" data-flash-status>{{ session('status') }}</p>
                @endif
                @if (session('error'))
                    <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="alert" data-flash-error>{{ session('error') }}</p>
                @endif
                {{ $slot }}
            </div>
        </div>
    </div>
</x-app-layout>
