@props(['title' => 'Dashboard'])
@php
    // Sidebar: [label, route name|null (not built yet), permission]. Active when the current route shares the name prefix.
    $menu = [
        ['Dashboard', 'admin.dashboard', 'dashboard.view'],
        ['Orders', 'admin.orders.index', 'orders.view'],
        ['Products', 'admin.products.index', 'catalog.manage'],
        ['Categories', 'admin.categories.index', 'catalog.manage'],
        ['Brands', 'admin.brands.index', 'catalog.manage'],
        ['Specifications', 'admin.attributes.index', 'catalog.manage'],
        ['Inventory & IMEI', null, 'inventory.manage'],
        ['Customers', null, 'customers.manage'],
        ['Coupons', null, 'coupons.manage'],
        ['Reviews', null, 'reviews.manage'],
        ['Banners', null, 'banners.manage'],
        ['Staff & roles', null, 'admins.manage'],
        ['Settings', null, 'settings.manage'],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · Admin {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-100 font-sans text-gray-900 antialiased" x-data="{ sidebarOpen: false }">
<div class="flex min-h-screen">
    {{-- Sidebar --}}
    <aside class="fixed inset-y-0 left-0 z-30 w-64 -translate-x-full transform bg-gray-900 text-gray-300 transition lg:static lg:translate-x-0"
           :class="{ 'translate-x-0': sidebarOpen }">
        <div class="flex h-16 items-center px-6 text-lg font-semibold text-white">{{ config('app.name') }} <span class="ml-2 rounded bg-indigo-600 px-2 py-0.5 text-xs">Admin</span></div>
        <nav class="space-y-1 px-3 py-4 text-sm">
            @foreach ($menu as [$label, $route, $permission])
                @can($permission)
                    @if ($route)
                        <a href="{{ route($route) }}"
                           @class(['flex items-center justify-between rounded-md px-3 py-2 hover:bg-gray-800 hover:text-white', 'bg-gray-800 text-white' => request()->routeIs($route, \Illuminate\Support\Str::beforeLast($route, '.index').'.*')])>
                            {{ $label }}
                            @if ($route === 'admin.orders.index' && ($pending = \App\Services\AdminOrderService::pendingCount()))
                                <span class="rounded-full bg-amber-500 px-2 py-0.5 text-[11px] font-semibold text-white" title="Pending orders" data-pending-orders>{{ $pending }}</span>
                            @endif
                        </a>
                    @else
                        <span class="flex items-center justify-between rounded-md px-3 py-2 text-gray-500" title="Coming soon">
                            {{ $label }} <span class="text-[10px] uppercase">Soon</span>
                        </span>
                    @endif
                @endcan
            @endforeach
        </nav>
    </aside>
    <div class="fixed inset-0 z-20 bg-black/40 lg:hidden" x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"></div>

    <div class="flex min-w-0 flex-1 flex-col">
        {{-- Top bar --}}
        <header class="flex h-16 items-center justify-between border-b bg-white px-4 lg:px-8">
            <div class="flex items-center gap-3">
                <button type="button" class="rounded p-2 lg:hidden" @click="sidebarOpen = true" aria-label="Open menu">☰</button>
                <h1 class="text-lg font-semibold">{{ $title }}</h1>
            </div>
            <div class="flex items-center gap-4 text-sm">
                <a href="{{ route('home') }}" target="_blank" class="text-gray-500 hover:text-gray-900">View store ↗</a>
                <span class="hidden sm:inline">{{ auth('admin')->user()->name }}
                    <span class="text-gray-400">({{ auth('admin')->user()->getRoleNames()->implode(', ') }})</span></span>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button class="rounded-md border px-3 py-1.5 hover:bg-gray-50">Log out</button>
                </form>
            </div>
        </header>

        <main class="flex-1 p-4 lg:p-8">
            @if (session('success'))
                <div class="mb-4 rounded-md bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="mb-4 rounded-md bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
            @endif
            {{ $slot }}
        </main>
    </div>
</div>
</body>
</html>
