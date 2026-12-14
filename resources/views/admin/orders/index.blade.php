@php
    use App\Enums\OrderStatus;
    use App\Enums\PaymentMethod;
    use App\Enums\PaymentStatus;

    $tabQuery = fn (?OrderStatus $status) => array_filter(['status' => $status?->value] + request()->except('status', 'page'), 'filled');
    $total = array_sum($counts);
@endphp
<x-admin.layout title="Orders">
    <div class="mb-6">
        <p class="text-sm text-gray-500">Customer orders, newest first. Open an order to confirm it, ship it, print it or cancel it.</p>
    </div>

    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
        {{-- Status tabs (counts follow the other filters) --}}
        <nav class="flex gap-1 overflow-x-auto border-b border-gray-200 px-3 pt-2 text-sm" aria-label="Order status">
            @foreach ([null, ...OrderStatus::cases()] as $tab)
                @php $active = $filters['status'] === $tab; @endphp
                <a href="{{ route('admin.orders.index', $tabQuery($tab)) }}" data-status-tab="{{ $tab?->value ?? 'all' }}"
                   @class(['-mb-px flex items-center gap-2 whitespace-nowrap border-b-2 px-3 py-2.5 font-medium',
                           'border-indigo-600 text-indigo-700' => $active,
                           'border-transparent text-gray-500 hover:text-gray-900' => ! $active])>
                    {{ $tab?->label() ?? 'All' }}
                    <span @class(['rounded-full px-2 py-0.5 text-xs tabular-nums',
                                  'bg-amber-100 text-amber-800' => $tab === OrderStatus::Pending && ($counts['pending'] ?? 0) > 0,
                                  'bg-gray-100 text-gray-600' => ! ($tab === OrderStatus::Pending && ($counts['pending'] ?? 0) > 0)])>{{ $tab ? ($counts[$tab->value] ?? 0) : $total }}</span>
                </a>
            @endforeach
        </nav>

        <div class="border-b border-gray-200 px-5 py-4">
            <x-admin.filter-bar :action="route('admin.orders.index')" placeholder="Code, name, phone or email...">
                @if ($filters['status'])
                    <input type="hidden" name="status" value="{{ $filters['status']->value }}">
                @endif
                <x-admin.filter-select name="payment" placeholder="Any payment status" :options="PaymentStatus::options()" />
                <x-admin.filter-select name="method" placeholder="Any payment method" :options="PaymentMethod::options()" />
                <label class="flex items-center gap-2 text-sm text-gray-500">From
                    <input type="date" name="from" value="{{ $filters['from']?->format('Y-m-d') }}" onchange="this.form.requestSubmit()"
                           class="rounded-md border-gray-300 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                </label>
                <label class="flex items-center gap-2 text-sm text-gray-500">to
                    <input type="date" name="to" value="{{ $filters['to']?->format('Y-m-d') }}" onchange="this.form.requestSubmit()"
                           class="rounded-md border-gray-300 py-2 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                </label>
            </x-admin.filter-bar>
            @if ($filtering)
                <p class="mt-3 text-sm text-gray-500">
                    Found <span class="font-medium text-gray-900">{{ $orders->total() }}</span> {{ Str::plural('order', $orders->total()) }}
                    @if ($filters['search'] !== '') for “<span class="font-medium text-gray-900">{{ $filters['search'] }}</span>”@endif
                </p>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium text-gray-500">
                    <tr>
                        <th class="px-5 py-3">Order</th>
                        <th class="px-5 py-3">Customer</th>
                        <th class="px-5 py-3 text-center">Items</th>
                        <th class="px-5 py-3 text-right">Total</th>
                        <th class="px-5 py-3">Payment</th>
                        <th class="px-5 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($orders as $order)
                        <tr class="hover:bg-gray-50" data-order-row="{{ $order->code }}">
                            <td class="whitespace-nowrap px-5 py-3">
                                <a href="{{ route('admin.orders.show', $order) }}" class="font-mono font-semibold text-indigo-600 hover:underline">{{ $order->code }}</a>
                                <p class="text-xs text-gray-500">{{ $order->created_at->format('d/m/Y H:i') }}</p>
                            </td>
                            <td class="px-5 py-3">
                                <p class="font-medium text-gray-900">{{ $order->shipping_name }}</p>
                                <p class="text-xs text-gray-500">
                                    {{ $order->shipping_phone }} · {{ $order->customer_email }}
                                    @if ($order->isGuestOrder()) · <span class="font-medium text-gray-400">Guest</span> @endif
                                </p>
                            </td>
                            <td class="px-5 py-3 text-center tabular-nums text-gray-700">{{ $order->unitCount() }}</td>
                            <td class="whitespace-nowrap px-5 py-3 text-right font-medium tabular-nums">{{ format_vnd($order->total) }}</td>
                            <td class="px-5 py-3">
                                <x-admin.payment-status :status="$order->payment_status" />
                                <p class="mt-1 text-xs text-gray-500">{{ $order->payment_method->label() }}</p>
                            </td>
                            <td class="px-5 py-3"><x-shop.order-status :status="$order->status" /></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center">
                                @if ($filtering || $filters['status'])
                                    <p class="text-sm text-gray-500">No orders match these filters.</p>
                                    <a href="{{ route('admin.orders.index') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:underline">Clear filters</a>
                                @else
                                    <p class="text-sm text-gray-500">No orders yet. They appear here as soon as customers check out.</p>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())
            <div class="border-t border-gray-200 px-5 py-3">{{ $orders->links() }}</div>
        @endif
    </div>
</x-admin.layout>
