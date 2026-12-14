{{-- Coloured badge for an App\Enums\OrderStatus. --}}
@props(['status'])
@php
    $colors = match ($status) {
        \App\Enums\OrderStatus::Pending => ['bg-amber-50 text-amber-700', 'bg-amber-500'],
        \App\Enums\OrderStatus::Confirmed => ['bg-sky-50 text-sky-700', 'bg-sky-500'],
        \App\Enums\OrderStatus::Shipping => ['bg-indigo-50 text-indigo-700', 'bg-indigo-500'],
        \App\Enums\OrderStatus::Completed => ['bg-green-50 text-green-700', 'bg-green-500'],
        \App\Enums\OrderStatus::Cancelled => ['bg-gray-100 text-gray-600', 'bg-gray-400'],
        \App\Enums\OrderStatus::Refunded => ['bg-purple-50 text-purple-700', 'bg-purple-500'],
    };
@endphp
<span {{ $attributes->class(['inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold', $colors[0]]) }} data-order-status="{{ $status->value }}">
    <span class="h-1.5 w-1.5 rounded-full {{ $colors[1] }}"></span>{{ $status->label() }}
</span>
