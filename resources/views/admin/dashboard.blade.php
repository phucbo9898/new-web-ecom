<x-admin.layout title="Tổng quan">
    @php
        $cards = [
            ['Doanh thu hôm nay', format_vnd($stats['revenue_today'])],
            ['Đơn hàng hôm nay', number_format($stats['orders_today'])],
            ['Đơn chờ xác nhận', number_format($stats['pending_orders'])],
            ['Khách hàng', number_format($stats['customers'])],
            ['Sản phẩm', number_format($stats['products'])],
            ['Biến thể sắp hết hàng', number_format($stats['low_stock'])],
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
    <p class="mt-8 text-sm text-gray-500">Biểu đồ doanh thu và báo cáo chi tiết sẽ được bổ sung ở Giai đoạn 6.</p>
</x-admin.layout>
