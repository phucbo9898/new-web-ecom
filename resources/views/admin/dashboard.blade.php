<x-admin.layout title="Dashboard">
    @php
        $cards = [
            ['Revenue today', format_vnd($stats['revenue_today'])],
            ['Orders today', number_format($stats['orders_today'])],
            ['Pending orders', number_format($stats['pending_orders'])],
            ['Customers', number_format($stats['customers'])],
            ['Products', number_format($stats['products'])],
            ['Low-stock variants', number_format($stats['low_stock'])],
        ];
    @endphp
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($cards as [$label, $value])
            <div class="rounded-lg bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-500">{{ $label }}</p>
                <p class="mt-2 text-2xl font-semibold">{{ $value }}</p>
            </div>
        @endforeach
    </div>
    <p class="mt-8 text-sm text-gray-500">Revenue charts and detailed reports are coming in phase 6.</p>
</x-admin.layout>
