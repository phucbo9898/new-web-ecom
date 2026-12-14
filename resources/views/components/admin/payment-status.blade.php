{{-- Pill for an App\Enums\PaymentStatus. --}}
@props(['status'])
@php
    $colors = match ($status) {
        \App\Enums\PaymentStatus::Paid => 'bg-green-50 text-green-700 ring-green-600/20',
        \App\Enums\PaymentStatus::Pending => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        \App\Enums\PaymentStatus::Failed => 'bg-red-50 text-red-700 ring-red-600/20',
        \App\Enums\PaymentStatus::Refunded => 'bg-purple-50 text-purple-700 ring-purple-600/20',
        \App\Enums\PaymentStatus::Unpaid => 'bg-gray-50 text-gray-600 ring-gray-500/20',
    };
@endphp
<span {{ $attributes->class(['inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset', $colors]) }} data-payment-status="{{ $status->value }}">{{ $status->label() }}</span>
