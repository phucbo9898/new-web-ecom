{{-- Order history. Expects $orders (paginator, items + product media loaded), $status (filter or null), $counts (status => count). --}}
@php
    $tabs = [null, ...\App\Enums\OrderStatus::cases()];
    $all = array_sum($counts);
@endphp

<x-shop.account-layout :title="__('My orders')">
    <div class="rounded-2xl bg-white p-4 shadow-sm sm:p-6">
        <h1 class="text-xl font-bold text-gray-900">{{ __('My orders') }}</h1>

        <nav class="-mx-1 mt-4 flex gap-1 overflow-x-auto border-b border-gray-100 pb-px" aria-label="{{ __('Filter by status') }}" data-order-tabs>
            @foreach ($tabs as $tab)
                @php
                    $count = $tab ? ($counts[$tab->value] ?? 0) : $all;
                    $active = $tab === $status;
                @endphp
                @continue($tab && $count === 0 && ! $active)
                <a href="{{ route('orders.index', $tab ? ['status' => $tab->value] : []) }}" @if ($active) aria-current="page" @endif
                   @class(['-mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium transition',
                       'border-indigo-600 text-indigo-700' => $active, 'border-transparent text-gray-500 hover:text-gray-800' => ! $active])>
                    {{ $tab ? $tab->label() : __('All') }}
                    <span @class(['rounded-full px-1.5 text-xs', 'bg-indigo-100' => $active, 'bg-gray-100' => ! $active])>{{ $count }}</span>
                </a>
            @endforeach
        </nav>

        @if ($orders->isEmpty())
            <div class="mt-6 flex flex-col items-center rounded-xl border-2 border-dashed border-gray-200 px-6 py-12 text-center" data-orders-empty>
                <svg class="h-10 w-10 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12l-1 13H7L6 7zm3 0V5a3 3 0 0 1 6 0v2" /></svg>
                <p class="mt-3 font-medium text-gray-900">{{ $status ? __('No orders with this status.') : __('You have not placed any orders yet.') }}</p>
                <a href="{{ route('products.index') }}" class="mt-4 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">{{ __('Start shopping') }}</a>
            </div>
        @else
            <ul class="mt-4 space-y-3" data-orders>
                @foreach ($orders as $order)
                    @php
                        $first = $order->items->first();
                        $image = $first?->product?->getFirstMediaUrl('images', 'thumb');
                        $more = $order->items->count() - 1;
                    @endphp
                    <li data-order="{{ $order->code }}">
                        <a href="{{ route('orders.show', $order->code) }}" class="block rounded-xl border border-gray-200 p-4 transition hover:border-indigo-300 hover:shadow-sm">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 pb-3">
                                <p class="text-sm">
                                    <span class="font-mono font-semibold text-gray-900">{{ $order->code }}</span>
                                    <span class="ml-2 text-gray-500">{{ $order->created_at->translatedFormat('d/m/Y H:i') }}</span>
                                </p>
                                <x-shop.order-status :status="$order->status" />
                            </div>
                            <div class="mt-3 flex items-center gap-4">
                                <span class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-gray-100 bg-gray-50 p-1">
                                    @if ($image)
                                        <img src="{{ $image }}" alt="" class="h-full w-full object-contain" loading="lazy">
                                    @else
                                        <svg class="h-8 w-8 text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="2.5" /></svg>
                                    @endif
                                </span>
                                <div class="min-w-0 flex-1 text-sm">
                                    <p class="line-clamp-1 font-medium text-gray-900">{{ $first?->product_name }}</p>
                                    @if ($first?->variant_name)
                                        <p class="text-xs text-gray-500">{{ $first->variant_name }}</p>
                                    @endif
                                    @if ($more > 0)
                                        <p class="mt-0.5 text-xs text-gray-500">{{ trans_choice('and :count more product|and :count more products', $more) }}</p>
                                    @endif
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="text-xs text-gray-500">{{ trans_choice(':count item|:count items', $order->unitCount()) }}</p>
                                    <p class="font-bold text-red-600">{{ format_vnd($order->total) }}</p>
                                </div>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $orders->links() }}</div>
        @endif
    </div>
</x-shop.account-layout>
