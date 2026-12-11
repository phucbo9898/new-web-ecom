@props(['title' => 'Bảng điều khiển'])
@php
    // Sidebar: [label, route name|null (not built yet), permission]. Active when the current route shares the name prefix.
    $menu = [
        ['Tổng quan', 'admin.dashboard', 'dashboard.view'],
        ['Đơn hàng', null, 'orders.view'],
        ['Sản phẩm', null, 'catalog.manage'],
        ['Danh mục', 'admin.categories.index', 'catalog.manage'],
        ['Thương hiệu', null, 'catalog.manage'],
        ['Thông số kỹ thuật', null, 'catalog.manage'],
        ['Kho & IMEI', null, 'inventory.manage'],
        ['Khách hàng', null, 'customers.manage'],
        ['Mã giảm giá', null, 'coupons.manage'],
        ['Đánh giá', null, 'reviews.manage'],
        ['Banner', null, 'banners.manage'],
        ['Nhân viên & phân quyền', null, 'admins.manage'],
        ['Cài đặt', null, 'settings.manage'],
    ];
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} · Quản trị {{ config('app.name') }}</title>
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
                           @class(['block rounded-md px-3 py-2 hover:bg-gray-800 hover:text-white', 'bg-gray-800 text-white' => request()->routeIs($route, \Illuminate\Support\Str::beforeLast($route, '.index').'.*')])>{{ $label }}</a>
                    @else
                        <span class="flex items-center justify-between rounded-md px-3 py-2 text-gray-500" title="Sắp có">
                            {{ $label }} <span class="text-[10px] uppercase">Sắp có</span>
                        </span>
                    @endif
                @endcan
            @endforeach
        </nav>
    </aside>
    <div class="fixed inset-0 z-20 bg-black/40 lg:hidden" x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"></div>

    <div class="flex flex-1 flex-col">
        {{-- Top bar --}}
        <header class="flex h-16 items-center justify-between border-b bg-white px-4 lg:px-8">
            <div class="flex items-center gap-3">
                <button type="button" class="rounded p-2 lg:hidden" @click="sidebarOpen = true" aria-label="Mở menu">☰</button>
                <h1 class="text-lg font-semibold">{{ $title }}</h1>
            </div>
            <div class="flex items-center gap-4 text-sm">
                <a href="{{ route('home') }}" target="_blank" class="text-gray-500 hover:text-gray-900">Xem cửa hàng ↗</a>
                <span class="hidden sm:inline">{{ auth('admin')->user()->name }}
                    <span class="text-gray-400">({{ auth('admin')->user()->getRoleNames()->implode(', ') }})</span></span>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button class="rounded-md border px-3 py-1.5 hover:bg-gray-50">Đăng xuất</button>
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
